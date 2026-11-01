const { test, expect } = require('@playwright/test');
const { openFirstWriteup } = require('./support/nav');

test('category pages list movies', { tag: '@anonymous' }, async ({ page }) => {
  for (const slug of ['cult', 'independent', 'international']) {
    await page.goto(`/movies/${slug}/`);
    await expect(page).toHaveTitle(new RegExp(slug, 'i'));
    await expect(page.locator('#primary article.type-movie').first()).toBeVisible();
  }
});

test('the about page loads', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/about/');
  await expect(page).toHaveTitle(/About/);
  await expect(page.getByRole('heading', { name: 'About', level: 1 })).toBeVisible();
});

test('movie pages have share buttons', { tag: '@anonymous' }, async ({ page }) => {
  await openFirstWriteup(page);
  const share = page.locator('.abh-movie-share');
  await expect(share).toBeVisible();
  await expect(share.getByRole('link', { name: 'Facebook' })).toBeVisible();
  await expect(share.getByRole('button', { name: 'Instagram' })).toBeVisible();
  await expect(share.getByRole('link', { name: 'Threads' })).toBeVisible();
});

test('numeric movie urls redirect to the pretty slug', { tag: '@anonymous' }, async ({ page, request }) => {
  await openFirstWriteup(page);
  const tmdb = await page.locator('.abh-guest-log').getAttribute('data-tmdb');
  expect(tmdb).toMatch(/^\d+$/);
  const pretty = new URL(page.url()).pathname.replace(/\/?$/, '/');
  test.skip(pretty === `/movie/${tmdb}/`, 'first writeup already uses the numeric slug');
  const numeric = `/movie/${tmdb}/`;
  const response = await request.get(numeric, { maxRedirects: 0 });
  expect(response.status()).toBe(301);
  expect(response.headers().location).toMatch(new RegExp(`${pretty.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}?$`));
  await page.goto(numeric);
  await expect(page).toHaveURL(new RegExp(`${pretty.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}?$`));
});

test('a movie with discs shows physical media', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  const titles = page.locator('#primary article.type-movie h2.entry-title');
  const count = Math.min(await titles.count(), 12);
  let found = false;
  for (let i = 0; i < count; i += 1) {
    await page.goto('/');
    await titles.nth(i).click();
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
    if ((await page.locator('#abh-discs .abh-disc-format').count()) < 1) {
      continue;
    }
    found = true;
    const watch = page.locator('.movie-page-watch');
    await expect(watch).toBeVisible();
    await expect(page.locator('#abh-discs')).toBeVisible();
    await expect(watch).toContainText('Where to watch');
    const inPrint = page.locator('.abh-discs > .abh-disc-list .abh-disc-format').first();
    const moreEd = page.locator('#abh-discs details.abh-disc-more summary');
    if (await inPrint.count()) {
      await expect(inPrint).toBeVisible();
    } else {
      await expect(moreEd).toBeVisible();
      await expect(moreEd).toHaveText('More editions');
    }
    await expect(page.locator('.abh-discs-empty')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Sign In to Add a Release' })).toHaveCount(0);
    await expect(page.locator('details.abh-disc-add')).toHaveCount(0);
    const discsBeforeWriteup = await page.evaluate(() => {
      const watchEl = document.querySelector('.movie-page-watch');
      const writeupEl = document.querySelector('.movie-editorial, .movie-overview');
      if (!watchEl || !writeupEl) return false;
      return !!(watchEl.compareDocumentPosition(writeupEl) & Node.DOCUMENT_POSITION_FOLLOWING);
    });
    expect(discsBeforeWriteup).toBe(true);
    break;
  }
  expect(found).toBe(true);
});
