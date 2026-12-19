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

  test('signup does not ask two film questions', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/register/?abh_joined=1');
    await expect(page.locator('.abh-signup-prompts')).toHaveCount(0);
    await expect(page.locator('.abh-first-run-prompt')).toHaveCount(0);
    await expect(page.locator('#abh-onboard-modal')).toHaveCount(0);
    await expect(page.getByText('A film you love', { exact: true })).toHaveCount(0);
    await expect(page.getByText("A film you've been meaning to see", { exact: true })).toHaveCount(0);
  });

  test('the homepage does not open an onboarding modal', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    await expect(page.locator('#abh-onboard-modal')).toHaveCount(0);
    await expect(page.locator('[data-abh-open-onboard]')).toHaveCount(0);
  });
});
