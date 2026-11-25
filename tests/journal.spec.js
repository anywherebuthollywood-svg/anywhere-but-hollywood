const { test, expect } = require('@playwright/test');
const { signIn } = require('./support/nav');
const { execFileSync } = require('node:child_process');

const MEMBER = 'abhplay1';
let socialWas = '0';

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

function deskSection(page, title) {
  return page.locator('section.abh-mystuff-row', {
    has: page.locator('.abh-mystuff-row-title', { hasText: title }),
  });
}

test.describe('journal', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(60_000);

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

  test('My Journal shows every noted film with its note, stars and dates', async ({ page }) => {
    const seeded = wp('library-seed', {
      ABH_ROWS: 2,
      ABH_WATCHED: 1,
      ABH_NOTES: 'Rewatched the print',
      ABH_RATING: 4,
    });
    expect(seeded.rows).toHaveLength(2);

    await signIn(page, MEMBER);
    await page.goto('/library/?tab=journal');

    await expect(page).toHaveTitle(/^My Journal\b/);
    await expect(page.locator('.library-journal-chip')).toHaveCount(0);
    await expect(page.getByRole('group', { name: 'Library shelves' })).toBeVisible();
    await expect(page.locator('.library-sort a.is-current')).toHaveText('Watched ↓');
    await expect(page.locator('.header-library-invite form.abh-movie-search .abh-search-mode-label')).toHaveText('Saw it');
    await expect(page.locator('.header-library-invite form.abh-movie-search')).toHaveAttribute('data-mode', 'watched');
    await expect(page.locator('.library-sort a[data-sort="rating-down"]')).toHaveCount(0);
    await expect(page.locator('.library-sort a[data-sort="rating-up"]')).toHaveCount(0);
    await expect(page.getByRole('group', { name: 'Sort by' }).getByText('My rating')).toHaveCount(0);

    const rows = page.locator('.abh-journal-index-row');
    await expect(rows).toHaveCount(2);

    const film = seeded.rows[0];
    const label = film.year ? `${film.title} (${film.year})` : film.title;
    const row = rows.filter({ has: page.getByText(label, { exact: true }) });
    await expect(row).toHaveCount(1);
    await expect(row.locator('.abh-journal-index-title')).toHaveText(label);
    await expect(row.locator('.abh-journal-index-stars .abh-avg-rating')).toHaveAttribute(
      'aria-label',
      'Rated 4.0 out of 5'
    );
    await expect(row.locator('.abh-journal-index-dates')).toContainText('Last watched');
    await expect(row.locator('.abh-journal-index-dates')).toContainText('Added');
    await expect(row.locator('.abh-journal-index-notes')).toHaveText(film.notes);

    // The index replaces the desk on this tab instead of stacking under it.
    await expect(page.locator('.abh-mystuff-desk')).toHaveCount(0);
    await expect(page.locator('.abh-mystuff-row')).toHaveCount(0);

    await row.locator('.abh-journal-index-title').click();
    await expect(page).toHaveURL(/\/movie\//);
  });

  test('a watcher who wrote no note sees the journal guide, not an empty list', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 1, ABH_WATCHED: 1 });
    expect(seeded.rows[0].notes).toBe('');

    await signIn(page, MEMBER);
    await page.goto('/library/?tab=journal');

    await expect(page.locator('.abh-journal-index-row')).toHaveCount(0);
    await expect(
      page.getByText('No journal notes yet. Mark a film watched and write a note to see it here.')
    ).toBeVisible();

    // The same film is still counted on the movies desk: no note, but watched.
    await page.goto('/library/?view=summary');
    await expect(deskSection(page, 'Watched').locator('.abh-mystuff-row-count')).toHaveText('1');
  });

  test('the movies desk counts saved films and hands off to My Journal', async ({ page }) => {
    const seeded = wp('library-seed', {
      ABH_ROWS: 2,
      ABH_WATCHED: 1,
      ABH_NOTES: 'Second look',
      ABH_RATING: 3,
    });
    expect(seeded.rows).toHaveLength(2);

    await signIn(page, MEMBER);
    await page.goto('/library/?view=summary');

    await expect(page.locator('.abh-header-loop-nav .abh-loop-nav-journal')).toHaveCount(0);
    const watched = deskSection(page, 'Watched');
    await expect(watched.locator('.movie-tile')).toHaveCount(2);
    await expect(watched.locator('.abh-mystuff-row-count')).toHaveText('2');
    await expect(page.locator('.abh-header-banner')).toHaveCount(0);
    await expect(page.locator('.header-promo-area')).toHaveCount(0);

    // The row's count is its own archive link; the film tiles stay on the desk.
    await watched.locator('.abh-mystuff-row-count').click();
    await expect(page).toHaveURL(/watched=1/);
    await expect(page.locator('.movie-tile')).toHaveCount(2);

    await page.goto('/library/?view=summary');
    await page.goto('/library/?watched=1');
    await page.goto('/library/?tab=journal');
    await expect(page).toHaveURL(/tab=journal/);
    await expect(page.locator('.abh-journal-index-row')).toHaveCount(2);
  });
});
