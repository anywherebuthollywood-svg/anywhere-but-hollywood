const { test, expect } = require('@playwright/test');
const { contextOptions, openFirstWriteup } = require('./support/nav');

const FBIA_UA =
  'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/10.0;]';

async function guestLibrary(page) {
  return page.evaluate(() => {
    try {
      return JSON.parse(localStorage.getItem('abh_guest_library') || '{}');
    } catch (err) {
      return {};
    }
  });
}

test.describe('facebook visit landing', () => {
  test('a guest rating stays on reload', async ({ page }) => {
    await openFirstWriteup(page);
    const tmdb = await page.locator('.abh-guest-log').getAttribute('data-tmdb');
    expect(tmdb).toMatch(/^\d+$/);

    await page.getByRole('radio', { name: '4 stars' }).click();
    await expect(page.getByRole('button', { name: 'I watched this' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByRole('radio', { name: '4 stars' })).toHaveAttribute('aria-checked', 'true');
    await expect(page.locator('.abh-guest-keep')).toContainText('Saved on this device');

    const stored = await guestLibrary(page);
    expect(stored[tmdb]).toEqual({ watched: true, rating: 4 });

    await page.reload();
    await expect(page.getByRole('button', { name: 'I watched this' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByRole('radio', { name: '4 stars' })).toHaveAttribute('aria-checked', 'true');
    await expect(page.locator('.abh-guest-keep')).toBeVisible();
  });

  test('I watched this is enough to keep a guest log', async ({ page }) => {
    await openFirstWriteup(page);
    await page.getByRole('button', { name: 'I watched this' }).click();
    await expect(page.getByRole('button', { name: 'I watched this' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('.abh-guest-keep')).toBeVisible();
    await expect(page.getByRole('radio', { name: '4 stars' })).toHaveAttribute('aria-checked', 'false');

    await page.reload();
    await expect(page.getByRole('button', { name: 'I watched this' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('.abh-guest-keep')).toBeVisible();
  });

  test('saved guest log offers a create-account prompt', async ({ page }) => {
    await openFirstWriteup(page);
    await page.getByRole('radio', { name: '3 stars' }).click();
    await page.getByRole('button', { name: 'Create a free account' }).click();
    const prompt = page.locator('#abh-login-prompt');
    await expect(prompt).toBeVisible();
    await expect(prompt).toContainText('Keep your log');
    await expect(prompt.getByRole('link', { name: 'Join free' })).toBeVisible();
    await expect(prompt.getByRole('link', { name: 'Sign in with email' })).toBeVisible();
  });

  test('more like this opens another writeup', async ({ page }) => {
    await openFirstWriteup(page);
    const from = page.url();
    const title = (await page.locator('h1.movie-page-title').innerText()).trim();
    const card = page.locator('.abh-more-like-card a').first();
    await expect(card).toBeVisible();
    await card.click();
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
    expect(page.url()).not.toBe(from);
    await expect(page.locator('h1.movie-page-title')).toBeVisible();
    await expect(page.locator('h1.movie-page-title')).not.toHaveText(title);
    await expect(page.locator('.movie-editorial, .movie-overview').first()).toBeVisible();
  });

  test('facebook in-app browser shows open in browser and hides Google', async ({ browser }, testInfo) => {
    const login = await browser.newContext(contextOptions(testInfo));
    const loginPage = await login.newPage();
    await loginPage.goto('/login/');
    const googleOnLogin = await loginPage.locator('a.abh-google-login').count();
    await login.close();

    const fbia = await browser.newContext({
      ...contextOptions(testInfo),
      userAgent: FBIA_UA,
    });
    const page = await fbia.newPage();
    await openFirstWriteup(page);
    await expect(page.locator('body')).toHaveClass(/abh-is-fbia/);
    const banner = page.locator('.abh-fbia-banner');
    await expect(banner).toBeVisible();
    await expect(banner).toContainText('Google sign-in often fails inside Facebook');
    await expect(banner.getByRole('button', { name: 'Open in browser' })).toBeVisible();
    await expect(banner.getByRole('button', { name: 'Copy link' })).toBeVisible();
    await expect(page.locator('a.abh-google-login')).toHaveCount(0);

    await page.goto('/login/');
    await expect(page.locator('a.abh-google-login')).toHaveCount(0);
    if (googleOnLogin > 0) {
      await expect(page.getByRole('link', { name: 'Continue with Google' })).toHaveCount(0);
    }
    await fbia.close();
  });
});
