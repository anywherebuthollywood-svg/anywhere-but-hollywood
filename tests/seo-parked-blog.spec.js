const { test, expect } = require('@playwright/test');
const { openFirstWriteup } = require('./support/nav');

/**
 * Regular (non-movie) posts are parked here until the real blog launches, so
 * they stay out of the index and out of the sitemap. Flipping
 * abh_seo_hide_blog_posts to false makes this file describe nothing.
 */
async function robotsMeta(page) {
  const tag = await page.locator('meta[name="robots"]').first().getAttribute('content');
  return String(tag || '').toLowerCase();
}

async function firstPostPath(page) {
  const res = await page.request.get('/wp-json/wp/v2/posts?per_page=1&status=publish');
  expect(res.ok(), 'the posts REST route should answer').toBe(true);
  const posts = await res.json();
  expect(Array.isArray(posts) && posts.length > 0, 'a published post should exist').toBe(true);
  return new URL(posts[0].link).pathname;
}

test.describe('parked blog', { tag: '@anonymous' }, () => {
  test('a regular post is noindex, follow', async ({ page }) => {
    await page.goto(await firstPostPath(page));

    const robots = await robotsMeta(page);
    expect(robots).toContain('noindex');
    expect(robots).toContain('follow');
  });

  test('the blog hub is noindex, follow', async ({ page }) => {
    await page.goto('/blog/');

    const robots = await robotsMeta(page);
    expect(robots).toContain('noindex');
    expect(robots).toContain('follow');
  });

  test('the sitemap omits posts and their taxonomies', async ({ page }) => {
    const index = await (await page.request.get('/wp-sitemap.xml')).text();
    expect(index).not.toContain('wp-sitemap-posts-post-1.xml');
    expect(index).not.toContain('wp-sitemap-taxonomies-category-1.xml');
    expect(index).not.toContain('wp-sitemap-taxonomies-post_tag-1.xml');
    expect(index).toContain('wp-sitemap-posts-movie-1.xml');

    const posts = await (await page.request.get('/wp-sitemap-posts-post-1.xml')).text();
    expect(posts).not.toContain('<loc>');
  });

  test('a movie writeup stays indexable', async ({ page }) => {
    await openFirstWriteup(page);

    expect(await robotsMeta(page)).not.toContain('noindex');
  });
});
