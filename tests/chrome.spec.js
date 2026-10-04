const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { expectLibraryNav, mobileNav, openFirstWriteup, signIn, tap } = require('./support/nav');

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
  return name;
}

async function addWatched(page) {
  await page.getByRole('button', { name: 'Add to Library' }).click();
  const modal = page.locator('#abh-library-journal-modal');
  await expect(modal).toBeVisible();
  await modal.locator('label.abh-library-watched').click();
  await modal.getByRole('button', { name: 'Today' }).click();
  await modal.locator('button[type="submit"]').click();
  await expect(page.getByRole('link', { name: 'View Library Entry' })).toBeVisible({ timeout: 15_000 });
}

async function postComment(page, text) {
  wp('release');
  await page.locator('#comment').fill(text);
  await page.getByRole('button', { name: 'Post' }).click();
  await expect(page).not.toHaveURL(/wp-comments-post\.php/);
  await expect(page.locator('.comment-content', { hasText: text })).toBeVisible();
}

test.describe('header chrome as a guest', { tag: '@anonymous' }, () => {
  test('the homepage invite, search, and catalog stay; My Library is not in the menu', async ({ page }) => {
    await page.goto('/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite.locator('strong')).toHaveText('Create a personal library');
    await expect(invite).not.toHaveClass(/is-logged-in/);
    await expect(page.locator('.abh-movie-search input[type="search"]')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Search', exact: true }).first()).toBeVisible();

    if (mobileNav(page)) {
      await expect(page.locator('.header-library-invite-action-mobile')).toBeVisible();
      await expect(page.locator('.header-library-invite-action-mobile')).toHaveText('Sign In');
      await expect(page.locator('.header-library-invite-action-desktop')).toBeHidden();
      const dockMin = await page.locator('.header-library-invite-dock').evaluate((el) => getComputedStyle(el).minHeight);
      expect(parseFloat(dockMin)).toBe(0);
    } else {
      await expect(page.locator('.header-library-invite-action-desktop')).toBeVisible();
      await expect(page.locator('.header-library-invite-action-desktop')).toHaveText('Join free');
      await expect(page.locator('.header-library-invite-action-mobile')).toBeHidden();
    }

    await expectLibraryNav(page, false);
  });

  test('theme can be toggled from the header', async ({ page }) => {
    await page.goto('/');
    const toggle = mobileNav(page)
      ? page.locator('.nav-bar-inner .abh-theme-toggle-slot .abh-theme-toggle')
      : page.locator('.abh-header-account .abh-theme-toggle').first();
    await expect(toggle).toBeVisible();
    const start = await page.evaluate(() => document.documentElement.getAttribute('data-abh-theme') || 'dark');
    await toggle.click();
    await expect.poll(async () => page.evaluate(() => document.documentElement.getAttribute('data-abh-theme'))).not.toBe(start);
    await toggle.click();
    await expect.poll(async () => page.evaluate(() => document.documentElement.getAttribute('data-abh-theme') || 'dark')).toBe(start);
  });

  test('the invite follows a guest onto interior pages and My Library leaves the menu', async ({ page }) => {
    await page.goto('/about/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite.locator('strong')).toHaveText('Create a personal library');
    await expect(invite).not.toHaveClass(/is-logged-in/);
    await expectLibraryNav(page, false);
  });

  test('a movie page shows the invite and a non-sticky conversation prompt', async ({ page }) => {
    await openFirstWriteup(page);
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite.locator('strong')).toHaveText('Create a personal library');
    await expectLibraryNav(page, false);

    await expect(page.getByRole('button', { name: 'Save with notes' })).toBeVisible();
    await expect(page.locator('.movie-page-watch')).toContainText('Where to Watch');

    const jump = page.locator('.abh-comment-jump-wrap');
    if (await jump.count()) {
      const position = await jump.evaluate((el) => getComputedStyle(el).position);
      expect(position).not.toBe('sticky');
      expect(position).not.toBe('fixed');
      await expect(page.locator('.abh-comment-jump')).toContainText('Sign in to add to the conversation');
    }
  });
});

test.describe('header chrome as a member', { tag: '@local' }, () => {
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

  test('the invite says My library, skips Open, and opens the library', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite).toHaveClass(/is-logged-in/);
    await expect(invite.locator('strong')).toHaveText('My library');
    await expect(page.locator('.header-library-invite-action')).toHaveCount(0);
    await expect(invite.getByText('Open', { exact: true })).toHaveCount(0);
    await expect(page.locator('.abh-movie-search input[type="search"]')).toBeVisible();
    await expectLibraryNav(page, false);

    await invite.locator('.header-library-invite-copy').click();
    await expect(page).toHaveURL(/\/library\/?$/);
  });

  test('the invite follows a member onto interior pages without a menu pill', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/about/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite).toHaveClass(/is-logged-in/);
    await expect(invite.locator('strong')).toHaveText('My library');
    await expectLibraryNav(page, false);
  });

  test('the library page wears the same invite box and drops the menu pill', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/library/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite).toHaveClass(/is-logged-in/);
    await expect(invite.locator('strong')).toHaveText('My library');
    await expectLibraryNav(page, false);
  });

  test('the homepage invite docks on scroll', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const box = page.locator('.header-library-invite');
    await expect(box).toBeVisible();
    await expect(box).not.toHaveClass(/is-docked/);
    const restHeight = await box.evaluate((el) => el.getBoundingClientRect().height);
    await page.evaluate(() => window.scrollTo(0, 800));
    await expect(box).toHaveClass(/is-docked/);
    if (mobileNav(page)) {
      const stuckHeight = await box.evaluate((el) => el.getBoundingClientRect().height);
      expect(Math.abs(stuckHeight - restHeight)).toBeLessThan(2);
    }
    await expect.poll(async () => box.evaluate((el) => getComputedStyle(el).position)).toBe('fixed');
    await page.evaluate(() => window.scrollTo(0, 0));
    await expect(box).not.toHaveClass(/is-docked/);
  });

  test('a journal viewing date jumps to that day on the calendar', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    await addWatched(page);
    await page.getByRole('link', { name: 'View Library Entry' }).click();
    const date = page.locator('a.journal-viewing-date');
    const href = await date.getAttribute('href');
    expect(href).toMatch(/view=viewings/);
    expect(href).toMatch(/#day-\d{4}-\d{2}-\d{2}/);
    await date.click();
    await expect(page).toHaveURL(/view=viewings/);
    const hash = new URL(page.url()).hash;
    expect(hash).toMatch(/^#day-\d{4}-\d{2}-\d{2}$/);
    const jumped = hash.slice(5);
    await expect(page.locator(`.abh-log-cal-day[data-date="${jumped}"]`)).toHaveClass(/is-jump/);
  });

  test('library watch filters stay on one compact row', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    await addWatched(page);
    await page.goto('/library/');
    const filter = page.locator('.watch-filter');
    await expect(filter).toBeVisible();
    await expect(page.getByRole('radiogroup', { name: 'Watch status' })).toContainText(/Unwatched \(\d+\)/);
    await expect(page.locator('.library-count')).toHaveCount(0);
    const wrap = await filter.evaluate((el) => getComputedStyle(el).flexWrap);
    expect(wrap).toBe('nowrap');
    if (mobileNav(page)) {
      const height = await filter.evaluate((el) => el.getBoundingClientRect().height);
      expect(height).toBeLessThanOrEqual(44);
    }
  });

  test('conversation tools sit in one row, stay in flow, and the arrow returns to comments', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const older = `chrome-older-${Date.now()}`;
    const newer = `chrome-newer-${Date.now()}`;
    await postComment(page, older);
    expect(wp('approve', { ABH_COMMENT_TOKEN: older }).ids.length).toBeGreaterThan(0);
    await page.reload();
    await postComment(page, newer);
    expect(wp('approve', { ABH_COMMENT_TOKEN: newer }).ids.length).toBeGreaterThan(0);
    await page.reload();

    const tools = page.locator('.abh-comment-tools');
    await expect(tools).toBeVisible();
    await expect(page.locator('.abh-comment-jump')).toContainText('Add to the conversation');
    const jumpPos = await page.locator('.abh-comment-jump-wrap').evaluate((el) => getComputedStyle(el).position);
    expect(jumpPos).not.toBe('sticky');
    expect(jumpPos).not.toBe('fixed');

    const sort = page.locator('#abh-comment-sort-dropdown');
    await expect(sort).toBeVisible();
    const toolsBox = await tools.boundingBox();
    const sortBox = await sort.boundingBox();
    expect(toolsBox && sortBox).toBeTruthy();
    expect(Math.abs(toolsBox.y - sortBox.y)).toBeLessThan(24);

    await expect(page.locator('#respond .form-submit .abh-back-top')).toBeVisible();
    await expect(page.locator('a.abh-back-top')).toHaveAttribute('href', '#comments');

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await tap(page.locator('a.abh-back-top'));
    await expect.poll(async () =>
      page.locator('#comments').evaluate((el) => Math.abs(el.getBoundingClientRect().top))
    ).toBeLessThan(160);

    await tap(page.locator('a.abh-comment-jump'));
    await expect.poll(async () =>
      page.locator('#respond').evaluate((el) => {
        const r = el.getBoundingClientRect();
        return r.top < window.innerHeight && r.bottom > 0;
      })
    ).toBe(true);
  });
});
