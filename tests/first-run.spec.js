const { test, expect } = require('@playwright/test');
const { signIn } = require('./support/nav');
const { execFileSync } = require('node:child_process');

const MEMBER = 'abhplay1';
const CUSTOM = 'Which film do you rewatch every autumn?';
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

function promptPool(page) {
  // The rotation is handed to the page as JSON, so the questions a member can
  // be asked are readable without waiting for the shuffle.
  return page.locator('[data-abh-signup] .abh-signup-pool').evaluate((el) => {
    try {
      return JSON.parse(el.textContent || '[]');
    } catch (error) {
      return [];
    }
  });
}

async function answer(page, query) {
  const form = page.locator('#abh-signup-prompt-search');
  const input = form.locator('input[type="search"]');
  await expect(input).toBeVisible();
  await input.fill(query);

  const hit = form.locator('.abh-movie-search-results li[data-index]').first();
  await expect(hit).toBeVisible({ timeout: 20_000 });
  const title = (await hit.locator('.abh-movie-search-title').innerText()).trim();
  await hit.click();

  await expect(page.locator('.abh-first-run-prompt:visible .abh-first-run-saved')).toHaveText('Saved as watched.');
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
    socialWas = result.social || '0';
  });

  test.afterAll(() => {
    wp('prompts-set');
    wp('cleanup', { ABH_SOCIAL_WAS: socialWas });
  });

  test.beforeEach(() => {
    wp('reset');
    wp('prompts-set');
  });

  test('the questions asked after signup are the ones the settings screen saved', async ({
    page,
  }) => {
    const saved = wp('prompts-set', { ABH_PROMPT: CUSTOM });
    expect(saved.prompt).toBe(CUSTOM);
    // A blank settings row is skipped, so the rest of the rotation is the
    // plugin's own list: thirty questions, three of them asked.
    expect(saved.pool).toBe(30);
    expect(saved.first).toBe(CUSTOM);

    await signIn(page, MEMBER);
    await page.goto('/register/?abh_joined=1');

    const card = page.locator('.abh-signup-prompts[data-abh-signup]');
    await expect(card).toBeVisible();
    await expect(card).toHaveAttribute('data-max', '3');
    await expect(card.locator('.abh-signup-step')).toHaveText('Question 1 of 3');

    const pool = await promptPool(page);
    expect(pool).toHaveLength(30);
    // Admin rows come before the defaults, so an edited prompt leads the list
    // the rotation draws from.
    expect(pool[0].q).toBe(CUSTOM);
    pool.forEach((item) => {
      expect(item.q.length).toBeGreaterThan(0);
      expect(item.h).toMatch(/^[0-9a-f]{12}$/);
    });

    // The card shows one of them, not a question invented by the page.
    const shown = (await card.locator('.abh-first-run-q').innerText()).trim();
    expect(pool.map((item) => item.q)).toContain(shown);
    await expect(card.locator('.abh-first-run-prompt')).toHaveCount(1);
  });

  test('answering a question saves the film as watched and moves to the next', async ({
    page,
  }) => {
    await signIn(page, MEMBER);
    await page.goto('/register/?abh_joined=1');

    const signup = page.locator('[data-abh-signup]');
    const asked = (await signup.locator('.abh-first-run-q').innerText()).trim();
    const picked = await answer(page, 'matrix');
    expect(picked.length).toBeGreaterThan(0);

    // The card keeps the question it asked while the answer lands, then steps on
    // to an unused one with a clean search field.
    await expect(signup.locator('.abh-signup-step')).toHaveText('Question 2 of 3');
    await expect(signup.locator('.abh-first-run-q')).not.toHaveText(asked);
    await expect(signup.locator('.abh-first-run-saved')).toBeHidden();
    await expect(page.locator('#abh-signup-prompt-search input[type="search"]')).toHaveValue('');

    // Saved as watched: the film is on the desk the question promised it to.
    await page.goto('/library/?view=summary');
    const watched = page.locator('section.abh-mystuff-row', {
      has: page.locator('.abh-mystuff-row-title', { hasText: 'Watched' }),
    });
    await expect(watched.locator('.abh-mystuff-row-count')).toHaveText('1');
    await expect(watched.locator('.movie-tile')).toHaveCount(1);
    // The tile names the film that was picked, not just any saved row.
    const filmTitle = picked.replace(/\s*\(\d{4}\)$/, '');
    await expect(watched.locator('.poster-link img')).toHaveAttribute(
      'alt',
      new RegExp(`^${filmTitle.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}`)
    );
  });

  test('a film answered into the library leaves the journal empty', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/register/?abh_joined=1');
    await answer(page, 'matrix');

    await page.goto('/library/?tab=journal');
    await expect(page.locator('.abh-journal-index-row')).toHaveCount(0);
    await expect(
      page.getByText('No journal notes yet. Mark a film watched and write a note to see it here.')
    ).toBeVisible();
  });
});
