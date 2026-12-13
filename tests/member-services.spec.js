const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { signIn } = require('./support/nav');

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

function gridChip(page, id) {
  return page.locator(`.abh-my-services-grid .abh-my-services-chip[data-id="${id}"]`);
}

async function expectChipsInsideCard(page) {
  const inside = await page.evaluate(() => {
    const card = document.querySelector('.abh-my-services');
    if (!card) return { ok: false, reason: 'missing card' };
    const box = card.getBoundingClientRect();
    const chips = Array.from(document.querySelectorAll('.abh-my-services-grid .abh-my-services-chip')).filter((el) => !el.hidden);
    if (!chips.length) return { ok: false, reason: 'no chips' };
    const spilled = chips.filter((el) => {
      const r = el.getBoundingClientRect();
      return r.right > box.right + 1 || r.left < box.left - 1;
    }).length;
    const cols = new Set(chips.slice(0, 8).map((el) => Math.round(el.getBoundingClientRect().left / 24)));
    return { ok: spilled === 0 && cols.size > 1, spilled, cols: cols.size, n: chips.length };
  });
  expect(inside.ok, JSON.stringify(inside)).toBe(true);
}

async function openYourServices(page) {
  await page.getByRole('navigation', { name: 'Picks and shelves' }).locator('.abh-loop-nav-services').first().click();
}

test.describe('member streaming services', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(60_000);

  let catalog;

  test.beforeAll(() => {
    wp('ensure');
    wp('stream-svcs-clear');
    catalog = wp('stream-svcs-catalog');
  });

  test.afterAll(() => {
    wp('stream-svcs-clear');
  });

  test('account menu opens a picker that saves and reloads', async ({ page }) => {
    test.skip(!catalog.picks || catalog.picks.length < 2, 'provider catalog is empty');
    const first = catalog.picks[0];
    const second = catalog.picks[1];
    await signIn(page, MEMBER);
    await page.goto('/');
    await openYourServices(page);
    await expect(page).toHaveURL(/services=1/);
    await expect(page).toHaveTitle(/^Your services\b/);
    await expect(page.locator('.abh-library-loop-nav .abh-loop-nav-services')).toHaveClass(/is-current/);
    await expect(page.locator('.abh-library-loop-nav .abh-loop-nav-services .abh-loop-nav-tally')).toHaveText(' (0)');
    await expect(page.locator('.abh-my-services')).toBeVisible();
    await expectChipsInsideCard(page);
    await expect(page.locator('.library-sort')).toHaveCount(0);
    await expect(page.locator('.abh-library-wrap > .abh-conjure')).toHaveCount(0);

    const a = gridChip(page, first.id);
    const b = gridChip(page, second.id);
    const mineA = page.locator(`.abh-my-services-mine-list .abh-my-services-chip[data-id="${first.id}"]`);
    const mineB = page.locator(`.abh-my-services-mine-list .abh-my-services-chip[data-id="${second.id}"]`);
    await expect(a).toBeVisible();
    await expect(b).toBeVisible();
    await expect(a).toHaveAttribute('aria-pressed', 'false');
    await a.click();
    await expect(a).toBeHidden();
    await expect(mineA).toBeVisible();
    await expect(mineA).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('.abh-my-services-status')).toHaveText('Saving…');
    await expect(page.locator('.abh-my-services-status')).toHaveText('Saved.');
    const search = page.locator('.abh-my-services-q');
    await search.fill(second.name);
    await expect(gridChip(page, first.id)).toBeHidden();
    await expect(mineA).toBeVisible();
    await b.click();
    await expect(b).toBeHidden();
    await expect(mineB).toBeVisible();
    await expect(mineB).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('.abh-my-services-status')).toHaveText('Saving…');
    await expect(page.locator('.abh-my-services-status')).toHaveText('Saved.');
    await expect(page.locator('.abh-my-services-mine-list .abh-my-services-chip')).toHaveCount(2);
    await expect(page.locator('.abh-library-loop-nav .abh-loop-nav-services .abh-loop-nav-tally')).toHaveText(' (2)');
    await expect(mineA).toBeVisible();
    await search.fill('');
    await expect(a).toBeHidden();
    await expect(b).toBeHidden();
    await expect(mineA).toHaveAttribute('aria-pressed', 'true');
    await expect(mineB).toHaveAttribute('aria-pressed', 'true');

    await page.reload();
    await expect(page.locator('.abh-library-loop-nav .abh-loop-nav-services .abh-loop-nav-tally')).toHaveText(' (2)');
    await expect(gridChip(page, first.id)).toBeHidden();
    await expect(gridChip(page, second.id)).toBeHidden();
    await expect(page.locator(`.abh-my-services-mine-list .abh-my-services-chip[data-id="${first.id}"]`)).toBeVisible();
    await expect(page.locator(`.abh-my-services-mine-list .abh-my-services-chip[data-id="${second.id}"]`)).toBeVisible();
    const saved = wp('stream-svcs-get');
    expect(saved.ids).toEqual(expect.arrayContaining([first.id, second.id]));
    await page.locator(`.abh-my-services-mine-list .abh-my-services-chip[data-id="${first.id}"]`).click();
    await expect(gridChip(page, first.id)).toBeVisible();
    await expect(page.locator(`.abh-my-services-mine-list .abh-my-services-chip[data-id="${first.id}"]`)).toHaveCount(0);
  });

  test('search filters the grid and add-on channels stay hidden until typed', async ({ page }) => {
    test.skip(!catalog.picks || catalog.picks.length < 2, 'provider catalog is empty');
    wp('stream-svcs-clear');
    const first = catalog.picks[0];
    const second = catalog.picks[1];
    await signIn(page, MEMBER);
    await page.goto('/library/?services=1');
    await expect(page.locator('.abh-my-services')).toBeVisible();
    const search = page.locator('.abh-my-services-q');
    await expect(search).toHaveCSS('background-color', 'rgb(22, 33, 41)');
    await expect(search).toHaveCSS('color', 'rgb(238, 244, 248)');
    await search.fill(first.name);
    await expect(gridChip(page, first.id)).toBeVisible();
    await expect(gridChip(page, second.id)).toBeHidden();
    await search.fill('ama');
    await expectChipsInsideCard(page);
    await search.fill('');
    await expect(gridChip(page, second.id)).toBeVisible();
    await expectChipsInsideCard(page);
    if (catalog.addon) {
      const addon = page.locator('.abh-my-services-grid .abh-my-services-chip').filter({ hasText: catalog.addon }).first();
      await expect(addon).toBeHidden();
      await search.fill(catalog.addon);
      await expect(addon).toBeVisible();
    }
  });

  test('Streaming list stays unfocused without saved services', async ({ page }) => {
    wp('stream-svcs-clear');
    await signIn(page, MEMBER);
    await page.goto('/library/?streaming=1');
    await expect(page).toHaveURL(/streaming=1/);
    await expect(page).not.toHaveURL(/svc=/);
    await expect(page).not.toHaveURL(/mine=/);
    const stack = page.locator('.abh-stack-streams').first();
    await expect(stack).toBeVisible();
    await expect(stack.locator('.abh-stack-streams-mine')).toHaveCount(0);
    await expect(stack.locator('.abh-stack-streams-item.is-open')).toHaveCount(0);
    await expect(stack.locator('.abh-stack-streams-yours')).toHaveAttribute('href', /services=1/);
  });

  test('Streaming list defaults to the saved services', async ({ page }) => {
    test.skip(!catalog.picks || catalog.picks.length < 1, 'provider catalog is empty');
    const id = catalog.picks[0].id;
    const saved = wp('stream-svcs-set', { ABH_SVCS: String(id) });
    expect(saved.ids).toEqual([id]);
    await signIn(page, MEMBER);
    await page.goto('/library/?streaming=1');
    await expect(page).toHaveURL(/streaming=1/);
    await expect(page).not.toHaveURL(/svc=/);
    await expect(page).not.toHaveURL(/mine=0/);
    await expect(page).not.toHaveURL(/services=1/);
    const stack = page.locator('.abh-stack-streams').first();
    await expect(stack).toBeVisible();
    const mine = stack.locator('.abh-stack-streams-mine');
    await expect(mine).toBeVisible();
    await expect(mine).toHaveAttribute('aria-checked', 'true');
    await expect(mine).toHaveText(/^\s*My services\s*$/);
    const chip = stack.locator(`a.abh-stack-streams-item[data-id="${id}"]`);
    if (await chip.count()) {
      await expect(chip).toHaveClass(/is-open/);
      await expect(chip).toHaveClass(/is-mine/);
    }
    await expect(stack.locator('.abh-stack-streams-conjure')).toHaveCount(0);
    await mine.click();
    await expect(page).toHaveURL(/mine=0/);
    await expect(page).not.toHaveURL(/svc=/);
    await expect(stack.locator('.abh-stack-streams-mine')).toHaveAttribute('aria-checked', 'false');
    if (await chip.count()) {
      await expect(chip).not.toHaveClass(/is-open/);
    }
    await stack.locator('.abh-stack-streams-mine').click();
    await expect(page).not.toHaveURL(/mine=0/);
    await expect(page).not.toHaveURL(/svc=/);
    await expect(stack.locator('.abh-stack-streams-mine')).toHaveAttribute('aria-checked', 'true');
    await stack.locator('.abh-stack-streams-yours').click();
    await expect(page).toHaveURL(/services=1/);
    await expect(page.locator('.abh-my-services')).toBeVisible();
  });

  test('homepage lists selected services between Watched and Pinboard', async ({ page }) => {
    test.skip(!catalog.picks || catalog.picks.length < 2, 'provider catalog is empty');
    const first = catalog.picks[0];
    const second = catalog.picks[1];
    wp('stream-svcs-clear');
    await signIn(page, MEMBER);
    await page.goto('/');
    const row = page.locator('.abh-home-services');
    const saw = page.locator('.abh-home-recent-saw');
    const pinboard = page.locator('.abh-home-pinboard');
    await expect(row).toBeVisible();
    await expect(row.locator('#abh-home-services-label')).toHaveText('Streaming services');
    const tab = row.locator('h2.abh-front-section-label .abh-front-section-link');
    await expect(tab).toHaveAttribute('href', /services=1/);
    await expect(row.locator('.abh-home-services-chip')).toHaveCount(0);
    await expect(row.locator('.abh-home-services-empty')).toBeVisible();
    await expect(row.locator('.abh-home-empty-copy')).toContainText('Tell us which services you have');
    const servicesCta = row.locator('.abh-home-empty-cta');
    await expect(servicesCta).toHaveText('Choose your services');
    await expect(servicesCta).toHaveAttribute('href', /services=1/);
    const sawBox = await saw.boundingBox();
    const rowBox = await row.boundingBox();
    const pinBox = await pinboard.boundingBox();
    expect(sawBox.y).toBeLessThan(rowBox.y);
    expect(rowBox.y).toBeLessThan(pinBox.y);
    wp('stream-svcs-set', { ABH_SVCS: `${first.id},${second.id}` });
    await page.reload();
    await expect(row.locator('.abh-home-services-empty')).toHaveCount(0);
    await expect(row.locator('.abh-home-services-chip')).toHaveCount(2);
    await expect(row.locator(`.abh-home-services-chip[data-id="${first.id}"]`)).toContainText(first.name);
    await expect(row.locator(`.abh-home-services-chip[data-id="${second.id}"]`)).toContainText(second.name);
    await tab.evaluate((el) => el.scrollIntoView({ block: 'center', inline: 'nearest' }));
    await tab.click({ force: true });
    await expect(page).toHaveURL(/services=1/);
    await expect(page.locator('.abh-my-services')).toBeVisible();
  });
});
