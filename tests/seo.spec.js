const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { openFirstWriteup } = require('./support/nav');

/**
 * Borrows a published catalog page through WP-CLI so the rule's two states --
 * no comment, an approved comment -- can be reached on the same film.
 */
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
      '/www/kinsta/public/anywherebuthollywood/tests/support/seo.php',
    ],
    { encoding: 'utf8' },
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

const fixtureAvailable = (() => {
  try {
    execFileSync('docker', ['exec', 'devkinsta_fpm', 'wp', '--allow-root', '--version'], { stdio: 'ignore' });
    return true;
  } catch (error) {
    return false;
  }
})();

async function robotsOf(page) {
  return (await page.locator('meta[name="robots"]').getAttribute('content')) || '';
}

async function canonicalPath(page) {
  const href = await page.locator('link[rel="canonical"]').getAttribute('href');
  return href ? new URL(href).pathname : '';
}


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

  test('a term archive canonicalises to itself', async ({ page }) => {
    for (const path of ['/movies/cult/', '/movies/international/']) {
      const res = await page.goto(path);
      expect(res.status(), `${path} should answer 200`).toBe(200);

      const hrefs = await page
        .locator('link[rel="canonical"]')
        .evaluateAll((els) => els.map((el) => el.getAttribute('href') || ''));
      expect(hrefs.length, `${path} should print exactly one canonical`).toBe(1);
      expect(hrefs[0].replace(/\/?$/, '/')).toBe(page.url().replace(/\/?$/, '/'));
    }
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

test.describe('empty archives and utility pages', { tag: '@anonymous' }, () => {
  test('an empty archive answers 404, not an empty page', async ({ page, request }) => {
    const tags = await (await request.get('/wp-json/wp/v2/tags?per_page=100')).json();
    const categories = await (await request.get('/wp-json/wp/v2/categories?per_page=100')).json();
    const emptyTag = tags.find((tag) => tag.count === 0);
    const emptyCategory = categories.find((category) => category.count === 0);
    test.skip(!emptyTag && !emptyCategory, 'every term on this site has a published post');

    const urls = [];
    if (emptyTag) urls.push(`/tag/${emptyTag.slug}/`);
    if (emptyCategory) urls.push(`/category/${emptyCategory.slug}/`);

    for (const url of urls) {
      const res = await page.goto(url);
      expect(res.status(), `${url} should answer 404`).toBe(404);
      const robots = await page.locator('meta[name="robots"]').getAttribute('content');
      expect(robots, `${url} should be noindex`).toContain('noindex');
    }
  });

  test('an archive with a post in it stays indexable', async ({ page, request }) => {
    const categories = await (await request.get('/wp-json/wp/v2/categories?per_page=100')).json();
    const filled = categories.find((category) => category.count > 0);
    test.skip(!filled, 'no category currently holds a published post');

    const res = await page.goto(`/category/${filled.slug}/`);
    expect(res.status(), `${filled.slug} should answer 200`).toBe(200);
    const robots = await page.locator('meta[name="robots"]').getAttribute('content');
    expect(robots || '').not.toContain('noindex');
  });

  test('the registration, search and legal screens stay out of the index', async ({ page }) => {
    for (const path of ['/register/', '/movie-search/', '/privacy-policy-2/']) {
      await page.goto(path);
      const robots = await page.locator('meta[name="robots"]').getAttribute('content');
      expect(robots, `${path} should be noindex`).toContain('noindex');
    }
  });

  test('the page sitemap advertises pages, not machinery', async ({ request }) => {
    const xml = await (await request.get('/wp-sitemap-posts-page-1.xml')).text();
    for (const path of ['/register/', '/library/', '/movie-search/', '/privacy-policy-2/']) {
      expect(xml, `${path} should not be in the sitemap`).not.toContain(path);
    }
    expect(xml).toContain('/movie-index/');
    expect(xml).toContain('/about/');
  });

  test('the blog page is advertised exactly when it has something to show', async ({ page, request }) => {
    const xml = await (await request.get('/wp-sitemap-posts-page-1.xml')).text();

    await page.goto('/blog/');
    const robots = (await page.locator('meta[name="robots"]').getAttribute('content')) || '';

    expect(
      xml.includes('/blog/'),
      'a page that says "No blog posts yet." belongs in neither the sitemap nor the index',
    ).toBe(!robots.includes('noindex'));
  });

  test('there is no user sitemap', async ({ request }) => {
    const xml = await (await request.get('/wp-sitemap.xml')).text();
    expect(xml).not.toContain('wp-sitemap-users');
    expect(xml).toContain('wp-sitemap-posts-movie-1.xml');
  });
});

test.describe('a catalog page earns its place in the index', { tag: '@anonymous' }, () => {
  test('a pending comment changes nothing; an approved one opens the page and the sitemap', async ({
    page,
    request,
  }) => {
    test.skip(!fixtureAvailable, 'Needs the DevKinsta docker CLI to borrow a catalog page.');

    const borrowed = wp('comment');
    test.skip(Boolean(borrowed.error), borrowed.error || '');

    try {
      expect(borrowed.indexable, 'a catalog page with no approved comment stays out').toBe(false);
      expect(borrowed.slug, 'and it has no public slug to be found at').toBe('');

      const before = await page.goto(borrowed.url);
      expect(before.status()).toBe(200);
      expect(await robotsOf(page)).toContain('noindex');
      expect(await canonicalPath(page)).toBe(new URL(borrowed.url).pathname);

      const beforeXml = await (await request.get('/wp-sitemap-posts-movie-1.xml')).text();
      expect(beforeXml, 'the sitemap and the noindex have to agree').not.toContain(`/movie/${borrowed.id}/`);

      const approved = wp('approve');
      expect(approved.indexable, "a reader's approved comment is the page's own content").toBe(true);
      expect(approved.slug).not.toBe('');
      expect(approved.in_sitemap).toBe(true);

      const after = await page.goto(borrowed.url);
      expect(after.status()).toBe(200);
      expect(new URL(page.url()).pathname, 'the film now answers at its own name').toBe(
        `/movie/${approved.slug}/`,
      );
      expect(await robotsOf(page)).not.toContain('noindex');
      expect(await canonicalPath(page)).toBe(`/movie/${approved.slug}/`);

      const afterXml = await (await request.get('/wp-sitemap-posts-movie-1.xml')).text();
      expect(afterXml).toContain(`/movie/${approved.slug}/`);
    } finally {
      const cleaned = wp('cleanup');
      expect(cleaned.removed, 'the probe leaves the film as it found it').toBe(1);
      expect(cleaned.indexable).toBe(false);
      expect(cleaned.slug).toBe('');
    }

    const restored = await page.goto(borrowed.url);
    expect(restored.status()).toBe(200);
    expect(await robotsOf(page), 'and the page is quiet again').toContain('noindex');
  });
});
