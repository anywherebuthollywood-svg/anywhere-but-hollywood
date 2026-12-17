const { test, expect } = require('@playwright/test');
const { mobileNav, openHeaderSearch, phoneHeader } = require('./support/nav');

async function headerSearch(page) {
  return openHeaderSearch(page);
}

async function typeQuery(form, query) {
  const input = form.locator('input[type="search"]');
  await expect(input).toBeVisible();
  await input.fill(query);
  return input;
}

// Catalog hits that already have a local page skip ensure and go straight to
// the permalink. These three tests are about the unresolved path, so the
// search JSON has to be a TMDB row with no permalink.
async function stubUnresolvedHit(page) {
  await page.route('**/wp-json/abh/v1/search**', async (route) => {
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify([
        {
          id: 603,
          title: 'The Matrix',
          year: '1999',
          poster_url: 'https://image.tmdb.org/t/p/w92/f89U3ADr1oiB1s9GkdPOEpCln3.jpg',
        },
      ]),
    });
  });
}

test.describe('movie search', { tag: '@anonymous' }, () => {
  test('the header search magnifier uses the count-icon stroke', async ({ page }) => {
    await page.goto('/');
    const submit = (await headerSearch(page)).locator('.abh-movie-search-submit');
    await expect(submit).toBeVisible();
    await expect(submit).toBeDisabled();
    const mark = submit.locator('.abh-library-action-svg');
    await expect(mark).toBeVisible();
    await expect(mark.locator('circle')).toHaveAttribute('stroke-width', '1.307');
    await expect(mark.locator('path')).toHaveAttribute('stroke-width', '1.307');
    await expect(mark.locator('circle')).toHaveAttribute('stroke', 'currentColor');
    await expect(submit.locator('.screen-reader-text')).toHaveText('Search');
    expect(await submit.evaluate((el) => getComputedStyle(el).opacity)).toBe('1');
    expect(await submit.evaluate((el) => getComputedStyle(el, '::before').content)).toMatch(/^(none|normal)?$/);
  });

  test('the header search invites a movie query', async ({ page }) => {
    await page.goto('/');
    const form = await headerSearch(page);
    const input = form.locator('input[type="search"]');
    await expect(input).toBeVisible();
    // Signed out there is no Catalog / Library / Featured toggle, so the field
    // names what it searches on both the compact and the desktop layout.
    await expect(input).toHaveAttribute('placeholder', 'Search (almost) any movie...');
    await expect(form.locator('.abh-search-mode')).toHaveCount(0);
  });

  test('compact search opens a sheet instead of crowding the header', async ({ page }) => {
    test.skip(!mobileNav(page), 'sheet is the compact header search');
    await page.goto('/');
    const form = await headerSearch(page);
    if (phoneHeader(page)) {
      await expect(form.locator('input[type="search"]')).toBeVisible();
      return;
    }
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

  test('a trailing year is sent as TMDB year, not as the title', async ({ request }) => {
    const response = await request.get('/wp-json/abh/v1/search?query=love%20birds%201969');
    expect(response.ok()).toBeTruthy();
    const rows = await response.json();
    expect(Array.isArray(rows)).toBeTruthy();
    const hit = rows.find((row) => Number(row.id) === 282050 || (String(row.year) === '1969' && /love birds/i.test(String(row.title))));
    expect(hit).toBeTruthy();
  });

  test('typing a query lists results and Escape closes them', async ({ page }) => {
    await page.goto('/');
    const form = await headerSearch(page);
    const input = await typeQuery(form, 'matrix');

    const results = form.locator('.abh-movie-search-results li[data-index]');
    await expect(results.first()).toBeVisible({ timeout: 15000 });
    await expect(results.first().locator('.abh-movie-search-title')).not.toBeEmpty();

    await input.press('ArrowDown');
    await expect(results.first()).toHaveClass(/is-active/);

    await input.press('Escape');
    await expect(form.locator('.abh-movie-search-results')).toBeHidden();
  });

  test('the results row says it is working while the query is out', async ({ page }) => {
    // A cold search waits on TMDB. Hold the answer so the row can be read in
    // the state it is in for those seconds.
    await page.route('**/wp-json/abh/v1/search*', async (route) => {
      await new Promise((resolve) => setTimeout(resolve, 1200));
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify([{ id: 603, title: 'The Matrix', year: 1999, poster_url: '' }]),
      });
    });

    await page.goto('/');
    const form = await headerSearch(page);
    await typeQuery(form, 'matrix');

    const busy = form.locator('.abh-movie-search-status.is-busy');
    await expect(busy).toBeVisible();
    await expect(busy).toHaveText('Searching…');
    await expect(busy.locator('.abh-movie-search-spin')).toBeVisible();
    // The dropdown is marked busy for assistive tech while it waits.
    await expect(form.locator('.abh-movie-search-results')).toHaveAttribute('aria-busy', 'true');

    // The spinner stands in the row the results land in, then gives way to it.
    await expect(form.locator('.abh-movie-search-results li[data-index]').first()).toBeVisible();
    await expect(form.locator('.abh-movie-search-status')).toHaveCount(0);
    await expect(form.locator('.abh-movie-search-results')).not.toHaveAttribute('aria-busy', 'true');
  });

  test('picking a film holds a spinner until its page answers', async ({ page }) => {
    await stubUnresolvedHit(page);
    await page.route('**/wp-admin/admin-ajax.php', async (route) => {
      const body = route.request().postData() || '';
      if (!body.includes('action=abh_ensure_movie')) {
        await route.continue();
        return;
      }
      // Creating the page reads the film's details from the providers, which
      // is the wait this row exists for.
      await new Promise((resolve) => setTimeout(resolve, 1200));
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ success: true, data: { url: '/movie/603/' } }),
      });
    });

    await page.goto('/');
    const form = await headerSearch(page);
    await typeQuery(form, 'matrix');
    const first = form.locator('.abh-movie-search-results li[data-index]').first();
    await expect(first).toBeVisible({ timeout: 15000 });
    await first.click();

    const busy = form.locator('.abh-movie-search-status.is-busy');
    await expect(busy).toBeVisible();
    await expect(busy).toHaveText('Loading film details…');
    await expect(busy.locator('.abh-movie-search-spin')).toBeVisible();
    // The list of hits gives way to the wait rather than closing behind it.
    await expect(form.locator('.abh-movie-search-results li[data-index]')).toHaveCount(0);

    await expect(page).toHaveURL(/\/movie\/603\/?$/);
  });

  test('a one character query keeps the result list closed', async ({ page }) => {
    await page.goto('/');
    const form = await headerSearch(page);
    await typeQuery(form, 'm');
    await page.waitForTimeout(750);
    await expect(form.locator('.abh-movie-search-results')).toBeHidden();
  });

  test('picking a result resolves the movie and navigates to it', async ({ page }) => {
    await stubUnresolvedHit(page);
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
    const form = await headerSearch(page);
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
    await stubUnresolvedHit(page);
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
    const form = await headerSearch(page);
    await typeQuery(form, 'matrix');
    const first = form.locator('.abh-movie-search-results li[data-index]').first();
    await expect(first).toBeVisible({ timeout: 15000 });
    await first.click();

    await expect(form.locator('.abh-movie-search-status')).toHaveText('Could not load that movie.');
    // A failed resolve stops the spinner instead of leaving it turning over a
    // page that will never arrive.
    await expect(form.locator('.abh-movie-search-spin')).toHaveCount(0);
    await expect(form.locator('.abh-movie-search-status.is-busy')).toHaveCount(0);
  });
});
