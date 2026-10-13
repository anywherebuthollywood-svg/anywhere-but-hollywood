const { test, expect } = require('@playwright/test');
const { openFirstWriteup } = require('./support/nav');

async function movieSchema(page) {
  const blocks = await page.locator('script[type="application/ld+json"]').allTextContents();
  for (const raw of blocks) {
    let parsed = null;
    try {
      parsed = JSON.parse(raw);
    } catch (err) {
      continue;
    }
    const nodes = Array.isArray(parsed) ? parsed : [parsed];
    const movie = nodes.find((node) => node && node['@type'] === 'Movie');
    if (movie) {
      return movie;
    }
  }
  return null;
}

test.describe('structured data', { tag: '@anonymous' }, () => {
  test('a writeup publishes Movie schema pointing at the live permalink', async ({ page }) => {
    await openFirstWriteup(page);

    const schema = await movieSchema(page);
    expect(schema, 'a writeup should emit schema.org Movie JSON-LD').toBeTruthy();
    expect(schema['@context']).toBe('https://schema.org');
    expect(String(schema.name)).not.toBe('');
    expect(schema.url).toMatch(/^https:\/\/anywherebuthollywood\.com\/movie\//);
    expect(String(schema.datePublished)).toMatch(/^\d{4}/);
    expect(String(schema.image)).toMatch(/^https:\/\//);
    expect(String(schema.description)).not.toBe('');
    expect(String(schema.description).length).toBeLessThanOrEqual(300);

    const directors = Array.isArray(schema.director) ? schema.director : [schema.director];
    expect(directors.length).toBeGreaterThan(0);
    for (const person of directors) {
      expect(person['@type']).toBe('Person');
      expect(String(person.name)).not.toBe('');
    }

    const heading = (await page.locator('h1.movie-page-title').textContent()) || '';
    expect(heading).toContain(String(schema.name));
  });

  test('the homepage declares a self-canonical', async ({ page }) => {
    await page.goto('/');
    const hrefs = await page
      .locator('link[rel="canonical"]')
      .evaluateAll((els) => els.map((el) => el.getAttribute('href') || ''));
    expect(hrefs.length).toBeGreaterThan(0);
    const home = new URL('/', page.url()).href;
    expect(hrefs.some((href) => href.replace(/\/?$/, '/') === home)).toBe(true);
  });

  test('a writeup canonicalises to itself', async ({ page }) => {
    await openFirstWriteup(page);
    const href = await page.locator('link[rel="canonical"]').first().getAttribute('href');
    expect(href).toBeTruthy();
    expect(href.replace(/\/?$/, '/')).toBe(page.url().replace(/\/?$/, '/'));
  });
});
