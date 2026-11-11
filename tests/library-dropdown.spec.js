const { test, expect } = require('@playwright/test');
const { mobileNav, signIn } = require('./support/nav');
const { execFileSync } = require('node:child_process');

const MEMBER = 'abhplay1';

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
      '/www/kinsta/public/anywherebuthollywood/tests/support/members.php',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

async function openWriteup(page, index = 0) {
  await page.goto('/');
  const title = page.locator('#primary article.type-movie h2.entry-title').nth(index);
  const name = (await title.innerText()).trim();
  await title.click();
  await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
  // The movie page's inline script binds the library controls on DOMContentLoaded,
  // so a click that lands before that is lost. Wait for it before any caller clicks.
  await page.waitForLoadState('domcontentloaded');
  return name;
}

async function addToSomeday(page) {
  await page.getByRole('button', { name: 'Add to Someday Stack', exact: true }).click();
  // The film page answers with where the film landed, not an acknowledgement:
  // one link per shelf, so the state is readable without leaving the writeup.
  await expect(page.getByRole('link', { name: 'In Someday Stack' })).toBeVisible({ timeout: 15_000 });
}

// The header box is one control with two datasets: Catalog suggests TMDB results,
// Someday Stack suggests the member's unwatched rows. That mode used to hide the
// list and hand the query straight to the page, so typing showed nothing and the
// only way to reach an entry was to submit and re-scan the grid.
test.describe('header library search', () => {
  test.setTimeout(90_000);
  let socialWas = '0';

  test.beforeAll(() => {
    const result = wp('ensure');
    if (result.error) {
      throw new Error(result.error);
    }
    socialWas = result.social || '0';
  });

  test.afterAll(() => {
    wp('cleanup', { ABH_SOCIAL_WAS: socialWas });
  });

  test.beforeEach(() => {
    wp('reset');
  });

  test('the search scope and library sort dropdowns close on an outside click', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/library/');

    const form = page.locator('.header-library-invite form.abh-movie-search');
    const outside = form.locator('input[type="search"]');
    if (mobileNav(page)) {
      // The compact header keeps the scope menu inside the open search sheet.
      await outside.click();
    }
    const mode = form.locator('.abh-search-mode-menu');
    await mode.locator('summary').click();
    await expect(mode).toHaveJSProperty('open', true);
    if (mobileNav(page)) {
      // The open sheet stacks the mode row over the field, so the sheet's
      // close control is the clear outside click on this width.
      await form.locator('.abh-movie-search-close').click();
    } else {
      await outside.click();
    }
    await expect(mode).toHaveJSProperty('open', false);

    // Reload so the compact search sheet does not cover the library toolbar.
    // The desk's Summary view sorts nothing, so the sort menu only exists on a
    // list: Next Up still has one after Someday Stack became Conjure-only.
    await page.goto('/library/?list=saved');
    const sort = page.locator('.library-sort-menu');
    await sort.locator('summary').click();
    await expect(sort).toHaveJSProperty('open', true);
    await page.locator('.header-library-invite input[type="search"]').click();
    await expect(sort).toHaveJSProperty('open', false);
  });

  test('Someday Stack mode suggests unwatched entries and opens the film', async ({ page }) => {
    await signIn(page, MEMBER);
    const seeded = await openWriteup(page, 0);
    await addToSomeday(page);

    const prefix = seeded.slice(0, 5);

    await page.goto('/library/');
    const box = page.locator('.header-library-invite form.abh-movie-search');
    await box.locator('input[type="search"]').click();
    await box.locator('.abh-search-mode-menu summary').click();
    const somedayOpt = box.locator('.abh-search-mode-opt[data-mode="someday"]');
    await somedayOpt.click();
    await expect(somedayOpt).toHaveAttribute('aria-pressed', 'true');

    const field = box.locator('input[type="search"]');
    const rows = page.locator('.abh-movie-search-results li[data-index]');

    // A prefix is enough: the query only has to match the row, not reproduce its
    // title, and the 250ms debounce means the fetch lands just after typing.
    await field.fill(prefix);
    await expect(rows.first()).toContainText(seeded, { timeout: 15_000 });

    // The TMDB attribution used to ride along with catalog (TMDB) results too.
    // It is now shown only on movie pages and in the site footer, so the header
    // dropdown must carry neither the rendered notice nor its template.
    await expect(page.locator('.abh-movie-search-results .abh-tmdb-credit')).toHaveCount(0);
    await expect(box.locator('.abh-movie-search-credit-tpl')).toHaveCount(0);

    await rows.first().click();
    await expect(page).toHaveURL(/\/movie\//);
    await expect(page.locator('#primary')).toContainText(seeded);
  });
});
