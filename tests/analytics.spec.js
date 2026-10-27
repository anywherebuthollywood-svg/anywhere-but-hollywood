const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

/**
 * The gate as PHP sees it: the copy actually being served, and what the public
 * site would decide with home_url() faked to it.
 */
function gate() {
  const output = execFileSync(
    'docker',
    [
      'exec',
      '-e',
      'ABH_TEST_ACTION=gate',
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval-file',
      '/www/kinsta/public/anywherebuthollywood/tests/support/analytics.php',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

test.describe('analytics', () => {
  test('a local copy asks Google for nothing', { tag: '@anonymous' }, async ({ page }) => {
    const thirdParty = [];
    page.on('request', (request) => {
      if (/googletagmanager\.com|google-analytics\.com/.test(request.url())) {
        thirdParty.push(request.url());
      }
    });

    await page.goto('/');
    await page.waitForLoadState('networkidle');

    // No tag, no noscript copy of one, no hint pointing at Google, no queue
    // behind one, and no request: Site Kit's GA4 and Tag Manager tags are held
    // off along with ours.
    await expect(page.locator('script[src*="googletagmanager"], script[src*="google-analytics"]')).toHaveCount(0);
    await expect(page.locator('noscript iframe[src*="googletagmanager"]')).toHaveCount(0);
    await expect(page.locator('link[href*="googletagmanager"], link[href*="google-analytics"]')).toHaveCount(0);
    expect(thirdParty).toEqual([]);
    expect(await page.evaluate(() => typeof window.gtag)).toBe('undefined');
  });

  test('the gate is the host, not a blanket off switch', { tag: '@anonymous' }, async () => {
    const reply = gate();

    // This copy: local on every count, with Site Kit held off alongside it.
    expect(reply.local.environment).toBe('local');
    expect(reply.local.live_site).toBe(false);
    expect(reply.local.should_print).toBe(false);
    expect(reply.local.allowed_env_types).toEqual(['']);
    expect(reply.local.tag_blocked).toBe(true);
    expect(reply.local.opted_out).toBe(true);

    // The public site: the gate steps aside, and the tag is still only due once
    // there is an ID to configure.
    expect(reply.public_no_id.live_site).toBe(true);
    expect(reply.public_no_id.should_print).toBe(false);
    expect(reply.public_no_id.allowed_env_types).toEqual(['production']);
    expect(reply.public_no_id.opted_out).toBe(false);

    expect(reply.public_with_id.live_site).toBe(true);
    expect(reply.public_with_id.should_print).toBe(true);
  });
});
