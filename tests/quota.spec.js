const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

function wp() {
  const output = execFileSync(
    'docker',
    [
      'exec',
      '-e',
      'ABH_TEST_ACTION=block',
      '-e',
      'ABH_PLAYWRIGHT=1',
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval-file',
      '/www/kinsta/public/anywherebuthollywood/tests/support/quota.php',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

test('Playwright requests cannot spend AI or paid API quota', { tag: '@local' }, () => {
  const check = wp();
  expect(check.playwright).toBe(true);
  expect(check.blocked).toEqual(
    expect.arrayContaining(['anthropic', 'upcmdb', 'upcitemdb', 'ebay', 'facebook'])
  );
  expect(check.blocked).not.toContain('tmdb');
  expect(check.leaked).toEqual(['tmdb']);
  expect(check.claude_blocked).toBe(true);
  expect(check.tmdb_blocked).toBe(false);
  expect(check.upc_blocked).toBe(true);
});
