const { test, expect } = require('@playwright/test');
const { newAbhContext, signIn } = require('./support/nav');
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

test.describe('movie page also-lines', () => {
  test.describe.configure({ mode: 'serial' });
  let socialWas = '0';

  test.beforeAll(() => {
    const result = wp('ensure');
    if (result.error) {
      throw new Error(result.error);
    }
    socialWas = result.social || '0';
  });

  test.afterAll(() => {
    wp('also-off');
    wp('cleanup', { ABH_SOCIAL_WAS: socialWas });
  });

  test.beforeEach(() => {
    wp('reset');
  });

  test('shows the latest other member for search, save, love, and discuss', async ({ browser }, testInfo) => {
    const seeded = wp('also-seed');
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(seeded.url).toMatch(/\/movie\//);

    const context = await newAbhContext(browser, testInfo);
    const page = await context.newPage();
    try {
      await signIn(page, MEMBER);
      await page.goto(new URL(seeded.url).pathname);
      const also = page.locator('.abh-also');
      await expect(also).toBeVisible();
      await expect(also.locator('.abh-also-searched')).toContainText(`${seeded.who} also searched for`);
      await expect(also.locator('.abh-also-saved')).toContainText(`${seeded.who} also saved`);
      await expect(also.locator('.abh-also-loved')).toContainText(`${seeded.who} also loved`);
      await expect(also.locator('.abh-also-discussed')).toContainText(`${seeded.who} also discussed`);
      const profile = page.locator('.abh-also-searched a.abh-also-who');
      await expect(profile).toHaveAttribute('href', /\/members\/abhplay2\/?/);
      await profile.click();
      await expect(page).toHaveURL(/\/members\/abhplay2\/?/);
      await expect(page.locator('h1.abh-profile-name')).toHaveText(seeded.who);
    } finally {
      await context.close();
    }
  });

  test('hides the lines when the social activity toggle is off', async ({ browser }, testInfo) => {
    const seeded = wp('also-seed');
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    wp('also-off');
    const context = await newAbhContext(browser, testInfo);
    const page = await context.newPage();
    try {
      await signIn(page, MEMBER);
      await page.goto(new URL(seeded.url).pathname);
      await expect(page.locator('.abh-also')).toHaveCount(0);
    } finally {
      await context.close();
    }
  });

  test('guests still see also-lines when social also is on', async ({ browser }, testInfo) => {
    const seeded = wp('also-seed');
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    const context = await newAbhContext(browser, testInfo);
    const page = await context.newPage();
    try {
      await page.goto(new URL(seeded.url).pathname);
      const also = page.locator('.abh-also');
      await expect(also).toBeVisible();
      await expect(also.locator('.abh-also-searched')).toContainText(`${seeded.who} also searched for`);
      await expect(also.locator('.abh-also-loved')).toContainText(`${seeded.who} also loved`);
    } finally {
      await context.close();
    }
  });

  test('also-lines omit the signed-in viewer', async ({ browser }, testInfo) => {
    const seeded = wp('also-seed');
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    const context = await newAbhContext(browser, testInfo);
    const page = await context.newPage();
    try {
      await signIn(page, 'abhplay2');
      await page.goto(new URL(seeded.url).pathname);
      // Other members can still fill the block; the viewer never appears in it.
      await expect(page.getByText(`${seeded.who} also`, { exact: false })).toHaveCount(0);
      await expect(page.locator('.abh-also-who', { hasText: seeded.who })).toHaveCount(0);
    } finally {
      await context.close();
    }
  });
});
