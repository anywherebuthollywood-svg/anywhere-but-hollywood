const { test, expect } = require('@playwright/test');
const { clickFeaturedPoster, openFirstWriteup } = require('./support/nav');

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

test('about page explains membership and shows guest previews', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/about/');
  const about = page.locator('article.abh-about');
  await expect(about).toBeVisible();
  await expect(about.locator('h1.abh-about-title')).toHaveText('Unusual Movies and Where to Find Them');
  await expect(about.getByRole('heading', { name: 'What members get' })).toBeVisible();
  await expect(about.getByRole('link', { name: 'Join free' })).toHaveAttribute('href', /\/register\/?/);
  await expect(about.locator('.abh-guest-preview').first()).toBeVisible();
});

test('movie pages have share buttons', { tag: '@anonymous' }, async ({ page }) => {
  await openFirstWriteup(page);
  const share = page.locator('.abh-movie-share');
  await expect(share).toBeVisible();
  await expect(share.locator('.abh-movie-share-toggle')).toHaveText(/Share/);
  await share.evaluate((el) => {
    el.open = true;
  });
  await expect(share.getByRole('link', { name: 'Facebook' })).toBeVisible();
  await expect(share.getByRole('button', { name: 'Instagram' })).toBeVisible();
  await expect(share.getByRole('link', { name: 'Threads' })).toBeVisible();
});

test('numeric movie urls redirect to the pretty slug', { tag: '@anonymous' }, async ({ page, request }) => {
  await openFirstWriteup(page);
  const tmdb = await page.locator('.movie-page-hero-journal-place').getAttribute('data-tmdb');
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
  const titles = page.locator('.abh-front-featured .abh-home-recent-cell:not(.is-more)');
  const count = Math.min(await titles.count(), 5);
  let found = false;
  for (let i = 0; i < count; i += 1) {
    await page.goto('/');
    await clickFeaturedPoster(titles.nth(i));
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
    if ((await page.locator('#abh-discs .abh-disc-format').count()) < 1) {
      continue;
    }
    found = true;
    const watch = page.locator('.movie-page-avail');
    await expect(watch).toBeVisible();
    await expect(page.locator('#abh-discs')).toBeVisible();
    await expect(watch).toContainText('How to see');
    await expect(watch).toContainText('Physical media');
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
    break;
  }
  expect(found).toBe(true);
});

// WCAG contrast ratio between a block of copy and the first opaque background
// behind it, so light-theme navy on a dark card fails the suite the way it
// fails a reader.
async function copyContrast(locator) {
  return locator.evaluate((cell) => {
    const element = cell.matches('a, button') ? cell : cell.querySelector('a, button') || cell;
    const channels = (value) => (String(value).match(/[\d.]+/g) || []).map(Number);
    const luminance = (rgb) => {
      const linear = rgb.slice(0, 3).map((channel) => {
        const value = channel / 255;
        return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
      });
      return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
    };
    let node = element;
    let backdrop = null;
    while (node && !backdrop) {
      const color = channels(getComputedStyle(node).backgroundColor);
      if (color.length >= 3 && (color.length < 4 || color[3] === 1)) {
        backdrop = color;
      }
      node = node.parentElement;
    }
    const text = luminance(channels(getComputedStyle(element).color));
    const box = luminance(backdrop || [255, 255, 255]);
    return (Math.max(text, box) + 0.05) / (Math.min(text, box) + 0.05);
  });
}

// The exported customizer CSS pins long-form copy to a light-theme navy with
// !important, which read at 1.5:1 on the dark card, and Foundation paints table
// bodies white, which left every movie index row blank on it. The dark theme
// has to out-specify those rules to undo them, so both are guarded here.
test('long-form copy stays readable on the dark theme', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/about/');
  const about = page.locator('.entry-content p').first();
  await expect(about).toBeVisible();
  expect(await copyContrast(about)).toBeGreaterThanOrEqual(4.5);

  await page.goto('/blog/');
  const firstPost = page.locator('.abh-blog-card a[href]').first();
  test.skip((await firstPost.count()) === 0, 'the blog page lists no posts');
  await firstPost.click();
  await expect(page.locator('body')).toHaveClass(/single-post/);
  const entry = page.locator('.entry-content p').first();
  await expect(entry).toBeVisible();
  expect(await copyContrast(entry)).toBeGreaterThanOrEqual(4.5);
});

test('every movie index row reads as text', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/movie-index/');
  const firstRow = page.locator('.abh-movie-index-table tbody tr').first();
  const samples = [
    page.locator('.abh-movie-index-table thead th').first(),
    page.locator('.abh-movie-index-table thead th a').first(),
    firstRow.locator('.abh-movie-index-title a'),
    firstRow.locator('td').nth(2),
  ];
  for (const sample of samples) {
    await expect(sample).toBeVisible();
    expect(await copyContrast(sample)).toBeGreaterThanOrEqual(4.5);
  }
});

