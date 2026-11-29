const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

function wp(action) {
  const output = execFileSync(
    'docker',
    [
      'exec',
      '-e',
      `ABH_TEST_ACTION=${action}`,
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval-file',
      '/www/kinsta/public/anywherebuthollywood/tests/support/worker-limits.php',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

test.describe('worker limits', { tag: '@local' }, () => {
  test('a listing purge clears the movie and homepage, not the whole cache', () => {
    const check = wp('purge');
    expect(check.clears_all).toBe(false);
    expect(check.clears_cdn).toBe(false);
    expect(check.clears_home).toBe(true);
    if (check.movie_id) {
      expect(check.clears_movie).toBe(true);
      expect(check.urls.some((url) => String(url).includes('kinsta-clear-cache'))).toBe(true);
    }
  });

  test('catalog TMDB search uses a short timeout; movie ensure keeps 20s', () => {
    const check = wp('tmdb-timeout');
    expect(check.search_cap).toBe(4);
    expect(check.search_timeout).toBe(4);
    expect(check.ensure_timeout).toBe(20);
  });

  test('a timed-out TMDB search does not fire year-split retries', () => {
    const check = wp('tmdb-no-retry');
    expect(check.tmdb_calls).toBe(1);
  });
});
