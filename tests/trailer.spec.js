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
      '/www/kinsta/public/anywherebuthollywood/tests/support/trailer.php',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

/**
 * The embed tests borrow a real movie and give it a trailer through WP-CLI, so
 * they only run where the DevKinsta container is up. Probe once, at load time,
 * and skip with a reason instead of exploding a Docker-free run.
 */
const fixtureAvailable = (() => {
  try {
    execFileSync('docker', ['exec', 'devkinsta_fpm', 'wp', '--allow-root', '--version'], { stdio: 'ignore' });
    return true;
  } catch (error) {
    return false;
  }
})();
const FIXTURE_SKIP = 'Needs the DevKinsta docker CLI to borrow a movie with a trailer.';

test('the trailer picker chooses the newest official YouTube trailer', { tag: '@local' }, () => {
  const res = wp('pick');
  expect(res.error).toBeUndefined();
  // Winner: official YouTube "Trailer", newest published_at. Clips, Vimeo,
  // teasers, unofficial and empty-key entries all lose.
  expect(res.best.site).toBe('YouTube');
  expect(res.best.key).toBe('trailerWinner');
  expect(res.best.url).toBe('https://www.youtube.com/watch?v=trailerWinner');
  expect(res.best.name).toBe('Official Trailer');
  // No usable video -> empty struct.
  expect(res.empty.key).toBe('');
  expect(res.empty.url).toBe('');
  // A lone teaser still counts when no trailer exists.
  expect(res.teaser_only.key).toBe('onlyTeaser');
});

test.describe('trailer embed on the writeup page', () => {
  let movie;

  test.beforeAll(() => {
    if (!fixtureAvailable) {
      return;
    }
    movie = wp('setup');
    expect(movie.error, movie.error).toBeUndefined();
    expect(movie.path).toMatch(/^\/movie\//);
  });

  test.afterAll(() => {
    if (fixtureAvailable) {
      wp('cleanup');
    }
  });

  test('renders a play button on the poster hero', { tag: '@anonymous' }, async ({ page }) => {
    test.skip(!fixtureAvailable, FIXTURE_SKIP);
    // Never let the embed actually reach YouTube; we only assert the src.
    await page.route(/youtube(-nocookie)?\.com/, (route) => route.abort());

    await page.goto(movie.path);

    const hero = page.locator(`.poster-hero[data-trailer="${movie.key}"]`);
    await expect(hero).toBeVisible();
    await expect(page.locator('.movie-page-head')).toHaveCount(0);
    await expect(page.locator('.movie-page-tmdb .movie-trailer-play')).toHaveCount(0);

    // Facade only: poster stays, no YouTube iframe before the click.
    await expect(page.locator('.movie-trailer-frame')).toHaveCount(0);
    await expect(hero.getByRole('button', { name: /play trailer/i })).toBeVisible();
  });

  test('loads the youtube-nocookie iframe on click', { tag: '@anonymous' }, async ({ page }) => {
    test.skip(!fixtureAvailable, FIXTURE_SKIP);
    await page.route(/youtube(-nocookie)?\.com/, (route) => route.abort());
    await page.goto(movie.path);

    const hero = page.locator('.poster-hero[data-trailer]');
    const before = await hero.evaluate((el) => el.getBoundingClientRect().height);
    await page.locator('.movie-trailer-play').click();

    const frame = page.locator('.movie-trailer-frame');
    await expect(frame).toHaveCount(1);
    const src = await frame.getAttribute('src');
    expect(src).toBe(
      `https://www.youtube-nocookie.com/embed/${movie.key}?autoplay=1&rel=0`
    );
    const playing = await hero.evaluate((el) => el.getBoundingClientRect().height);
    expect(Math.abs(playing - before)).toBeLessThan(6);

    await page.getByRole('button', { name: 'Expand trailer' }).click();
    await expect(hero).toHaveClass(/is-expanded/);
    const expanded = await hero.evaluate((el) => el.getBoundingClientRect().height);
    expect(expanded).toBeGreaterThan(playing + 20);
  });
});
