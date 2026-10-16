const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { PASSWORD, dismissAdminEmailConfirm, signIn: signInAs } = require('./support/nav');

const ADMIN = 'abhplayadmin';

// The playwright administrator is created and deleted per spec by whichever
// block needs it, so it is ensured here rather than assumed to be left over.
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
      '/www/kinsta/public/anywherebuthollywood/tests/support/admin.php',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

async function signIn(page) {
  await signInAs(page, ADMIN, PASSWORD, { clearCookies: true });
  await dismissAdminEmailConfirm(page);
}

test.describe('plot facts at a pick', { tag: '@local' }, () => {
  test.setTimeout(60_000);

  test.beforeAll(() => {
    const result = wp('ensure');
    if (result.error) {
      throw new Error(result.error);
    }
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  // The beats are distilled at the pick and handed back in the ensure response,
  // so this is the one place that shows the round trip: catalog creation is a
  // different door and distils nothing (tests/support/plot-pick.php, which runs
  // the real handler for both, is where that boundary is pinned).
  test('picking a film fills the read-only copy under the Draft box', async ({ page }) => {
    await signIn(page);
    await page.goto('/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup', {
      waitUntil: 'domcontentloaded',
    });
    await expect(page.getByRole('heading', { name: 'Compose', level: 1 })).toBeVisible();

    // Nothing picked yet: the slot is there and empty, waiting on a response.
    const slot = page.locator('#abh_plot_facts_slot');
    await expect(slot).toHaveCount(1);
    await expect(slot).toHaveText('');

    // Lady in White is already on the site, so this pick creates nothing.
    await page.locator('#abh_tmdb_query').fill('Lady in White');
    const first = page.locator('#abh_tmdb_results li button').first();
    await expect(first).toContainText('Lady in White');
    await first.click();

    await expect(page.locator('#abh_movie_id')).toHaveValue('8112');
    await expect(slot.locator('details.abh-plot-facts')).toBeVisible();
    await expect(slot).toContainText('Plot facts in this request');
    // The panel is not on this page yet, so no jump control is offered.
    await expect(slot.locator('.abh-plot-jump')).toHaveCount(0);
  });

  // The copy filled in after a pick is built by JavaScript, and the control that
  // sends an editor to the Film Facts box is delegated for it. Both have to keep
  // working on a page that already has a film, where the copy is server-rendered.
  test('the jump control still opens Film Facts and focuses the beats box', async ({ page }) => {
    await signIn(page);
    await page.goto('/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=8112', {
      waitUntil: 'domcontentloaded',
    });

    const box = page.locator('#abh_plot_facts_slot details.abh-plot-facts');
    await expect(box).toBeVisible();
    const jump = page.locator('#abh_plot_facts_slot .abh-plot-jump');
    await expect(jump).toBeVisible();

    const panel = page.locator('.abh-film-facts-wrap');
    await expect(panel).not.toHaveAttribute('open', /.*/);
    await jump.click();
    await expect(panel).toHaveAttribute('open', '');
    await expect(page.locator('#abh_fact_cf_plot')).toBeFocused();
  });
});
