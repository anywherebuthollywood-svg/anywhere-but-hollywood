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
    movie = wp('setup');
    expect(movie.error, movie.error).toBeUndefined();
    expect(movie.path).toMatch(/^\/movie\//);
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  test('renders a click-to-load facade above About the Film', { tag: '@anonymous' }, async ({ page }) => {
    // Never let the embed actually reach YouTube; we only assert the src.
    await page.route(/youtube(-nocookie)?\.com/, (route) => route.abort());

    await page.goto(movie.path);

    const trailer = page.locator(`.movie-trailer[data-trailer="${movie.key}"]`);
    await expect(trailer).toBeVisible();

    // Sits in the right column, above the "About the Film" heading.
    await expect(page.locator('.movie-page-tmdb .movie-trailer')).toHaveCount(1);
    const orderedCorrectly = await page.evaluate(() => {
      const t = document.querySelector('.movie-page-tmdb .movie-trailer');
      const about = document.querySelector('.movie-page-tmdb .movie-page-about');
      if (!t || !about) return false;
      return !!(t.compareDocumentPosition(about) & Node.DOCUMENT_POSITION_FOLLOWING);
    });
    expect(orderedCorrectly).toBe(true);

    // Facade only: no YouTube iframe before the click.
    await expect(page.locator('.movie-trailer-frame')).toHaveCount(0);
    const play = trailer.getByRole('button', { name: /play trailer/i });
    await expect(play).toBeVisible();
  });

  test('loads the youtube-nocookie iframe on click', { tag: '@anonymous' }, async ({ page }) => {
    await page.route(/youtube(-nocookie)?\.com/, (route) => route.abort());
    await page.goto(movie.path);

    await page.locator('.movie-trailer-play').click();

    const frame = page.locator('.movie-trailer-frame');
    await expect(frame).toHaveCount(1);
    const src = await frame.getAttribute('src');
    expect(src).toBe(
      `https://www.youtube-nocookie.com/embed/${movie.key}?autoplay=1&rel=0`
    );
  });
});
