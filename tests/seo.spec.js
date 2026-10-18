const { test, expect } = require('@playwright/test');
const { openFirstWriteup } = require('./support/nav');

async function schemaOfType(page, type) {
  const blocks = await page.locator('script[type="application/ld+json"]').allTextContents();
  for (const raw of blocks) {
    let parsed = null;
    try {
      parsed = JSON.parse(raw);
    } catch (err) {
      continue;
    }
    const nodes = Array.isArray(parsed) ? parsed : [parsed];
    const node = nodes.find((entry) => entry && entry['@type'] === type);
    if (node) {
      return node;
    }
  }
  return null;
}

async function movieSchema(page) {
  return schemaOfType(page, 'Movie');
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

test.describe('page metadata', { tag: '@anonymous' }, () => {
  test('the homepage names the site in its description and share tags', async ({ page }) => {
    await page.goto('/');

    const description = await page.locator('meta[name="description"]').first().getAttribute('content');
    expect(description, 'the homepage should carry a description').toBeTruthy();
    expect(description.toLowerCase()).toContain('anywhere but hollywood');
    expect(description.length).toBeLessThanOrEqual(160);

    const siteName = await page.locator('meta[property="og:site_name"]').first().getAttribute('content');
    expect(siteName).toBe('Anywhere But Hollywood');

    const ogUrl = await page.locator('meta[property="og:url"]').first().getAttribute('content');
    expect(ogUrl).toBe(new URL('/', page.url()).href);
  });

  test('a page that is not a film describes itself too', async ({ page }) => {
    await page.goto('/about/');

    const description = await page.locator('meta[name="description"]').first().getAttribute('content');
    expect(description, '/about/ should carry a description').toBeTruthy();
    expect(description.length).toBeGreaterThan(40);

    const ogType = await page.locator('meta[property="og:type"]').first().getAttribute('content');
    expect(ogType).toBe('website');

    const ogUrl = await page.locator('meta[property="og:url"]').first().getAttribute('content');
    expect(ogUrl.replace(/\/?$/, '/')).toBe(page.url().replace(/\/?$/, '/'));
  });

  test('the homepage publishes a WebSite entity for the brand', async ({ page }) => {
    await page.goto('/');

    const site = await schemaOfType(page, 'WebSite');
    expect(site, 'the homepage should emit schema.org WebSite JSON-LD').toBeTruthy();
    expect(site['@context']).toBe('https://schema.org');
    expect(site.name).toBe('Anywhere But Hollywood');
    expect(site.url).toBe(new URL('/', page.url()).href);
  });

  test('a writeup keeps exactly one description and one og:type', async ({ page }) => {
    await openFirstWriteup(page);
    expect(await page.locator('meta[name="description"]').count()).toBe(1);
    expect(await page.locator('meta[property="og:type"]').count()).toBe(1);
  });
});
