const { test, expect } = require('@playwright/test');
const { signIn } = require('./support/nav');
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

function promptPool(page) {
  return page.locator('[data-abh-signup] .abh-signup-pool').evaluate((el) => {
    try {
      return JSON.parse(el.textContent || '[]');
    } catch (error) {
      return [];
    }
  });
}

function titleRe(picked) {
  const filmTitle = picked.replace(/\s*\(\d{4}\)$/, '');
  return new RegExp(`^${filmTitle.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}`);
}

async function answer(page, formId, query, toast) {
  const form = page.locator(`#${formId}`);
  const input = form.locator('input[type="search"]');
  await expect(input).toBeVisible();
  await input.fill(query);

  const hit = form.locator('.abh-movie-search-results li[data-index]').first();
  await expect(hit).toBeVisible({ timeout: 20_000 });
  const title = (await hit.locator('.abh-movie-search-title').innerText()).trim();
  await hit.click();

  const card = page.locator('.abh-first-run-prompt', { has: form });
  await expect(card.locator('.abh-first-run-saved')).toHaveText(toast);
  return title;
}

test.describe('first run', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(90_000);

  test.beforeAll(() => {
    const result = wp('ensure');
    if (result.error) {
      throw new Error(result.error);
    }
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  test.beforeEach(() => {
    wp('reset');
  });

  test('signup asks a loved film and a Someday film together', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/register/?abh_joined=1');

    const card = page.locator('.abh-signup-prompts[data-abh-signup]');
    await expect(card).toBeVisible();
    await expect(card).toHaveAttribute('data-max', '2');
    await expect(card.locator('.abh-signup-step')).toHaveCount(0);
    await expect(card.locator('.abh-first-run-q').nth(0)).toHaveText('A film you love');
    await expect(card.locator('.abh-first-run-q').nth(1)).toHaveText("A film you've been meaning to see");
    await expect(card.locator('.abh-onboard-continue')).toHaveText('Take me to my library');

    const pool = await promptPool(page);
    expect(pool).toHaveLength(2);
    expect(pool[0].q).toBe('A film you love');
    expect(pool[0].shelf).toBe('loved');
    expect(pool[1].q).toBe("A film you've been meaning to see");
    expect(pool[1].shelf).toBe('someday');
    await expect(card.locator('.abh-first-run-prompt')).toHaveCount(2);
  });

  test('a loved pick and a Someday pick land on the right shelves', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/register/?abh_joined=1');

    const signup = page.locator('[data-abh-signup]');
    const liked = await answer(page, 'abh-signup-prompt-search-1', 'matrix', 'Saved as Loved it.');
    expect(liked.length).toBeGreaterThan(0);
    await expect(signup.locator('.abh-onboard-continue')).toHaveText('Find my picks');

    const later = await answer(page, 'abh-signup-prompt-search-2', 'godfather', 'Saved to Someday Stack.');
    expect(later.length).toBeGreaterThan(0);

    await signup.locator('.abh-onboard-continue').click();
    await expect(page).toHaveURL(/\/picks\/?/);

    await page.goto('/library/?watched=1&loved=1');
    await expect(page.locator('.abh-library-grid .movie-tile')).toHaveCount(1);
    await expect(page.locator('.abh-library-grid .poster-link img')).toHaveAttribute('alt', titleRe(liked));

    await page.goto('/library/?unwatched=1&avail=any');
    await expect(page.locator('.abh-library-grid .movie-tile')).toHaveCount(1);
    await expect(page.locator('.abh-library-grid .poster-link img')).toHaveAttribute('alt', titleRe(later));
  });

  test('skipping both questions goes to the library', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/register/?abh_joined=1');

    const signup = page.locator('[data-abh-signup]');
    await signup.locator('.abh-onboard-continue').click();
    await expect(page).toHaveURL(/\/library\/?/);
  });

  test('a loved pick leaves the journal empty', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/register/?abh_joined=1');
    await answer(page, 'abh-signup-prompt-search-1', 'matrix', 'Saved as Loved it.');

    await page.goto('/library/?tab=journal');
    await expect(page.locator('.abh-journal-index-row')).toHaveCount(0);
    await expect(
      page.getByText('No journal notes yet. Mark a film watched and write a note to see it here.')
    ).toBeVisible();
  });
});
