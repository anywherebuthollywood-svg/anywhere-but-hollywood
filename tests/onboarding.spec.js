const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { openFirstWriteup, signIn, signOut, PASSWORD } = require('./support/nav');

const VERIFIED = 'abhplayok';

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

/**
 * All of these depend on the account having an empty library and no recorded
 * dismissal, so every test resets both through onboarding-reset first.
 */
test.describe('onboarding', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(90_000);

  test.beforeAll(() => {
    const result = wp('ensure');
    if (result.error) {
      throw new Error(result.error);
    }
  });

  test.afterAll(() => {
    wp('onboarding-reset', { ABH_TEST_LOGIN: VERIFIED });
    wp('cleanup');
  });

  test('a guest sees a sign-in first-run panel, not a one-line dead end', async ({ page }) => {
    await page.context().clearCookies();
    await page.goto('/library/');

    const panel = page.locator('.abh-onboarding-library');
    await expect(panel).toBeVisible();
    await expect(
      page.getByRole('heading', { name: 'Keep a library of what you watch' })
    ).toBeVisible();
    await expect(panel.locator('form.abh-movie-search input[type="search"]')).toBeVisible();
    await expect(page.locator('.library-search-empty')).toHaveCount(0);
  });

  test('an empty library shows the first-run panel and its search actually works', async ({
    page,
  }) => {
    wp('onboarding-reset', { ABH_TEST_LOGIN: VERIFIED });
    await signIn(page, VERIFIED, PASSWORD);
    await page.goto('/library/');

    const panel = page.locator('.abh-onboarding-library');
    await expect(panel).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Your library is empty' })).toBeVisible();
    await expect(page.locator('.abh-library-grid')).toHaveCount(0);
    await expect(panel.locator('.abh-onboarding-step')).toHaveCount(3);

    // The point of putting the search box in the empty state: the next action
    // is one keystroke away, on a page that previously offered nothing at all.
    const form = panel.locator('form.abh-movie-search');
    await form.locator('input[type="search"]').fill('matrix');
    await form.locator('button[type="submit"]').click();
    await expect(form.locator('.abh-movie-search-results li[data-index]').first()).toBeVisible({
      timeout: 20_000,
    });

    await signOut(page);
  });

  test('saving a title replaces the panel with the grid', async ({ page }) => {
    wp('onboarding-reset', { ABH_TEST_LOGIN: VERIFIED });
    await signIn(page, VERIFIED, PASSWORD);
    await openFirstWriteup(page);

    await page.getByRole('button', { name: 'Add to Library' }).click();
    const modal = page.locator('#abh-library-journal-modal');
    await expect(modal).toBeVisible();
    await modal.locator('form.abh-library-journal button[type="submit"]').click();
    await expect(page.getByRole('link', { name: 'View Library Entry' })).toBeVisible({
      timeout: 20_000,
    });

    await page.goto('/library/');
    await expect(page.locator('.abh-onboarding-library')).toHaveCount(0);
    await expect(page.locator('.abh-library-grid')).toBeVisible();

    await signOut(page);
  });

  test('the movie-page tip shows once and records its dismissal', async ({ page }) => {
    wp('onboarding-reset', { ABH_TEST_LOGIN: VERIFIED });
    await signIn(page, VERIFIED, PASSWORD);
    await openFirstWriteup(page);

    const tip = page.locator('[data-abh-onboarding="movie"]');
    await expect(tip).toBeVisible();
    await tip.locator('[data-abh-onboarding-dismiss="movie"]').click();
    await expect(tip).toBeHidden();

    // Dismissal is user meta, so it has to survive a fresh page load.
    await expect
      .poll(() => wp('onboarding-meta', { ABH_TEST_LOGIN: VERIFIED }).movie, { timeout: 20_000 })
      .toBe('1');
    await page.reload();
    await expect(page.locator('[data-abh-onboarding="movie"]')).toHaveCount(0);

    await signOut(page);
  });

  test('the journal modal explains its fields on a first save', async ({ page }) => {
    wp('onboarding-reset', { ABH_TEST_LOGIN: VERIFIED });
    await signIn(page, VERIFIED, PASSWORD);
    await openFirstWriteup(page);

    await page.getByRole('button', { name: 'Add to Library' }).click();
    const modal = page.locator('#abh-library-journal-modal');
    await expect(modal).toBeVisible();

    const intro = modal.locator('.abh-journal-intro');
    await expect(intro).toBeVisible();
    await expect(intro).toContainText('Rating');
    await expect(intro).toContainText('Watched');

    await expect
      .poll(() => wp('onboarding-meta', { ABH_TEST_LOGIN: VERIFIED }).journal, { timeout: 20_000 })
      .toBe('1');

    // Leave no dialog on screen: the overlay intercepts the header sign-out.
    await modal.locator('.abh-confirm-close').click();
    await expect(modal).toBeHidden();

    await signOut(page);
  });
});
