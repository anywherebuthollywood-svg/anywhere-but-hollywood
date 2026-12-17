const { test, expect } = require('@playwright/test');
const { clickFeaturedPoster, mobileNav, openHeaderSearch, phoneHeader, signIn } = require('./support/nav');
const { watchMovieReload } = require('./support/journal');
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
  const cell = page.locator('.abh-front-featured .abh-home-recent-cell').nth(index);
  const name = ((await cell.getAttribute('aria-label')) || '').replace(/\s*\(\d{4}\)\s*$/, '').trim();
  await clickFeaturedPoster(cell);
  await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
  // The movie page's inline script binds the library controls on DOMContentLoaded,
  // so a click that lands before that is lost. Wait for it before any caller clicks.
  await page.waitForLoadState('domcontentloaded');
  return name;
}

async function addToSomeday(page) {
  const btn = page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Someday', exact: true });
  const reloaded = watchMovieReload(page);
  await btn.click();
  await expect(page.locator('.movie-page-hero-journal-place button.movie-page-hero-journal-someday')).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
  await reloaded;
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

  test('the search scope dropdown closes on an outside click', async ({ page }) => {
    test.skip(phoneHeader(page), 'phones close search from the overlay, not an outside field click');
    await signIn(page, MEMBER);
    await page.goto('/library/');

    const form = await openHeaderSearch(page);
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
  });

  test('Someday Stack mode suggests unwatched entries and opens the film', async ({ page }) => {
    test.skip(phoneHeader(page), 'phone overlay hides the search-mode sheet');
    await signIn(page, MEMBER);
    const seeded = await openWriteup(page, 0);
    await addToSomeday(page);

    const token = (seeded.split(/\s+/).find((word) => word.replace(/[^A-Za-z0-9]/g, '').length >= 4) || seeded).replace(
      /[^A-Za-z0-9].*$/,
      ''
    );
    const prefix = token || seeded.slice(0, 8);

    await page.goto('/library/').catch(async (err) => {
      if (!String(err.message || '').includes('ERR_ABORTED')) throw err;
      await page.waitForLoadState('load').catch(() => {});
      await page.goto('/library/');
    });
    const box = await openHeaderSearch(page);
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
