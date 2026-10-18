const { test, expect } = require('@playwright/test');
const { mobileNav } = require('./support/nav');

function headerSearch(page) {
  return page.locator('form.abh-movie-search').first();
}

async function typeQuery(form, query) {
  const input = form.locator('input[type="search"]');
  await expect(input).toBeVisible();
  await input.fill(query);
  return input;
}

test.describe('movie search', { tag: '@anonymous' }, () => {
  test('the header search invites a movie query', async ({ page }) => {
    await page.goto('/');
    const input = headerSearch(page).locator('input[type="search"]');
    await expect(input).toBeVisible();
    // Signed out there is no Catalog / Watchlist / Featured toggle, so the field
    // names what it searches on both the compact and the desktop layout.
    await expect(input).toHaveAttribute('placeholder', 'Search (almost) any movie...');
    await expect(headerSearch(page).locator('.abh-search-mode')).toHaveCount(0);
  });

  test('compact search opens a sheet instead of crowding the header', async ({ page }) => {
    test.skip(!mobileNav(page), 'sheet is the compact header search');
    await page.goto('/');
    const form = headerSearch(page);
    await expect(form.locator('.abh-movie-search-close')).toBeHidden();
    await form.locator('input[type="search"]').click();
    await expect(form).toHaveClass(/is-sheet-open/);
    await expect(form.locator('.abh-movie-search-close')).toBeVisible();
    await form.locator('.abh-movie-search-close').click();
    await expect(form).not.toHaveClass(/is-sheet-open/);
  });

  test('the featured endpoint rejects a missing or empty query', async ({ request }) => {
    const missing = await request.get('/wp-json/abh/v1/featured');
    expect(missing.status()).toBe(400);
    expect((await missing.json()).code).toBe('rest_missing_callback_param');

    const empty = await request.get('/wp-json/abh/v1/featured?query=');
    expect(empty.status()).toBe(400);
    expect((await empty.json()).code).toBe('abh_bad_request');
  });

  test('the search endpoint returns TMDB matches', async ({ request }) => {
    const response = await request.get('/wp-json/abh/v1/search?query=matrix');
    expect(response.ok()).toBeTruthy();

    const rows = await response.json();
    expect(Array.isArray(rows)).toBeTruthy();
    expect(rows.length).toBeGreaterThan(0);

    const match = rows.find((row) => /matrix/i.test(String(row.title)));
    expect(match).toBeTruthy();
    expect(Number.isInteger(match.id)).toBe(true);
    expect(String(match.poster_url)).toMatch(/^https:\/\//);
  });

  test('typing a query lists results and Escape closes them', async ({ page }) => {
    await page.goto('/');
    const form = headerSearch(page);
    const input = await typeQuery(form, 'matrix');

    const results = form.locator('.abh-movie-search-results li[data-index]');
    await expect(results.first()).toBeVisible({ timeout: 15000 });
    await expect(results.first().locator('.abh-movie-search-title')).not.toBeEmpty();

    await input.press('ArrowDown');
    await expect(results.first()).toHaveClass(/is-active/);

    await input.press('Escape');
    await expect(form.locator('.abh-movie-search-results')).toBeHidden();
  });

  test('a one character query keeps the result list closed', async ({ page }) => {
    await page.goto('/');
    const form = headerSearch(page);
    await typeQuery(form, 'm');
    await page.waitForTimeout(750);
    await expect(form.locator('.abh-movie-search-results')).toBeHidden();
  });

  test('picking a result resolves the movie and navigates to it', async ({ page }) => {
    let ensureBody = '';
    await page.route('**/wp-admin/admin-ajax.php', async (route) => {
      const body = route.request().postData() || '';
      if (!body.includes('action=abh_ensure_movie')) {
        await route.continue();
        return;
      }
      ensureBody = body;
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ success: true, data: { url: '/movie/603/' } }),
      });
    });

    await page.goto('/');
    const form = headerSearch(page);
    await typeQuery(form, 'matrix');
    const first = form.locator('.abh-movie-search-results li[data-index]').first();
    await expect(first).toBeVisible({ timeout: 15000 });
    await first.click();

    await expect(page).toHaveURL(/\/movie\/603\/?$/);
    expect(ensureBody).toContain('action=abh_ensure_movie');
    expect(ensureBody).toContain('tmdb_id=');
    expect(ensureBody).toContain('nonce=');
  });

  test('a failed resolve reports the error status', async ({ page }) => {
    await page.route('**/wp-admin/admin-ajax.php', async (route) => {
      const body = route.request().postData() || '';
      if (!body.includes('action=abh_ensure_movie')) {
        await route.continue();
        return;
      }
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ success: false }),
      });
    });

    await page.goto('/');
    const form = headerSearch(page);
    await typeQuery(form, 'matrix');
    const first = form.locator('.abh-movie-search-results li[data-index]').first();
    await expect(first).toBeVisible({ timeout: 15000 });
    await first.click();

    await expect(form.locator('.abh-movie-search-status')).toHaveText('Could not load that movie.');
  });
});
