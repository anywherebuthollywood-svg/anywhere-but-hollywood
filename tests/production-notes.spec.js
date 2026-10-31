const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { PASSWORD, dismissAdminEmailConfirm, signIn: signInAs } = require('./support/nav');

const ADMIN = 'abhplayadmin';

// What a read answers with. The hook is the first sentence of the notes, the way
// abh_production_notes_hook() reads them, so the line the button writes can be
// checked against the box it came from — on both screens, from the same notes.
const NOTES =
  'The crew hauled a 320-ton steamship over a hill in the Peruvian Amazon. The shoot took four years.';
const HOOK = 'The crew hauled a 320-ton steamship over a hill in the Peruvian Amazon.';
const SOURCE = 'https://en.wikipedia.org/wiki/Fitzcarraldo';
const READ = 'Production facts read from Fitzcarraldo. The next draft opens on them.';

// The read is answered in the browser, so this spec never asks Wikipedia and the
// answer is the same on every run. Everything else on both screens is the site's
// own: the film comes from tests/support/production-notes-live.php, and the
// compose page is the one staff use.
function wpFile(action, file, extra = []) {
  const output = execFileSync(
    'docker',
    [
      'exec',
      ...extra,
      '-e',
      `ABH_TEST_ACTION=${action}`,
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval-file',
      `/www/kinsta/public/anywherebuthollywood/tests/support/${file}`,
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

const wp = (action) => wpFile(action, 'production-notes-live.php');
const wpAdmin = (action) => wpFile(action, 'admin.php');

async function signIn(page) {
  await signInAs(page, ADMIN, PASSWORD, { clearCookies: true });
  await dismissAdminEmailConfirm(page);
}

test.describe('production facts', { tag: '@local' }, () => {
  test.setTimeout(60_000);

  let movie = 0;

  test.beforeAll(() => {
    const admin = wpAdmin('ensure');
    if (admin.error) {
      throw new Error(admin.error);
    }
    const fixture = wp('ensure');
    if (fixture.error) {
      throw new Error(fixture.error);
    }
    movie = fixture.movie_id;
  });

  test.afterAll(() => {
    wp('cleanup');
    wpAdmin('cleanup');
  });

  test('Compose reads the facts and puts one in the Angle box', async ({ page }) => {
    await signIn(page);
    await page.route('**/admin-ajax.php', async (route) => {
      const posted = route.request().postData() || '';
      if (!posted.includes('abh_production_notes_read')) {
        return route.continue();
      }
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          data: { notes: NOTES, source: SOURCE, title: 'Fitzcarraldo', hook: HOOK, message: READ },
        }),
      });
    });

    await page.goto(`/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=${movie}`, {
      waitUntil: 'domcontentloaded',
    });
    await page.locator('.abh-film-facts-wrap > summary').click();

    const box = page.locator('#abh_fact_cf_production_notes');
    const hook = page.locator('#abh_notes_hook');
    const angle = page.locator('#abh_claude_angle');

    // The field is on the screen under its own label, empty, and there is
    // nothing to hook the Angle box to until something is read.
    await expect(page.getByText('Production facts', { exact: true })).toBeVisible();
    await expect(box).toHaveValue('');
    await expect(hook).toBeDisabled();
    await expect(page.locator('#abh_notes_source')).toBeHidden();

    await page.locator('#abh_notes_read').click();

    await expect(box).toHaveValue(NOTES);
    await expect(page.locator('#abh_notes_status')).toHaveText(READ);
    await expect(page.locator('#abh_notes_source')).toBeVisible();
    await expect(page.locator('#abh_notes_source a')).toHaveAttribute('href', SOURCE);
    await expect(hook).toBeEnabled();

    // The hook goes into the Angle box, which is the one part of a request that
    // is staff words rather than record fields, and an angle already written is
    // not thrown away without being asked about.
    await angle.fill('A different angle.');
    page.once('dialog', (dialog) => dialog.accept());
    await hook.click();
    await expect(angle).toHaveValue(`Open on this fact: ${HOOK}`);
  });

  test('the classic movie editor shows the facts and can hook them too', async ({ page }) => {
    wpFile('seed', 'production-notes-live.php', ['-e', `ABH_TEST_NOTES=${NOTES}`]);
    await signIn(page);
    // abh_page=1 is the classic editor. Without it a movie edit is redirected to
    // Compose, which is where the panel that drafts normally lives.
    await page.goto(`/wp-admin/post.php?post=${movie}&action=edit&abh_page=1`, {
      waitUntil: 'domcontentloaded',
    });

    const panel = page.locator('details.abh-claude-notes');
    await expect(panel).toBeVisible();
    await panel.locator('summary').click();
    await expect(panel).toContainText(NOTES);
    await expect(panel.locator('a', { hasText: 'Compose' })).toHaveCount(1);

    const angle = page.locator('#abh_claude_angle');
    await expect(angle).toHaveValue('');
    await panel.getByRole('button', { name: 'Use This Hook' }).click();
    await expect(angle).toHaveValue(`Open on this fact: ${HOOK}`);
  });
});
