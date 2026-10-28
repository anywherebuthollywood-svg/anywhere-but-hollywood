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

test('a pasted trailer link resolves to a YouTube video id', { tag: '@local' }, () => {
  const res = wp('url-key');
  expect(res.error).toBeUndefined();
  // The shapes staff paste when TMDB has no trailer.
  expect(res.keys['https://www.youtube.com/watch?v=dfeUzm6KF4g']).toBe('dfeUzm6KF4g');
  expect(res.keys['https://www.youtube.com/watch?v=dfeUzm6KF4g&t=30s']).toBe('dfeUzm6KF4g');
  expect(res.keys['http://youtube.com/watch?v=abc123XYZ_-']).toBe('abc123XYZ_-');
  expect(res.keys['https://m.youtube.com/watch?v=dfeUzm6KF4g']).toBe('dfeUzm6KF4g');
  expect(res.keys['https://youtu.be/dfeUzm6KF4g']).toBe('dfeUzm6KF4g');
  expect(res.keys['https://youtu.be/dfeUzm6KF4g?si=xyz']).toBe('dfeUzm6KF4g');
  expect(res.keys['https://www.youtube.com/shorts/dfeUzm6KF4g']).toBe('dfeUzm6KF4g');
  expect(res.keys['https://www.youtube.com/embed/dfeUzm6KF4g']).toBe('dfeUzm6KF4g');
  expect(res.keys['https://www.youtube-nocookie.com/embed/dfeUzm6KF4g']).toBe('dfeUzm6KF4g');
  // A bare video id counts too.
  expect(res.keys['dfeUzm6KF4g']).toBe('dfeUzm6KF4g');
  // Anything the player cannot play gets no id, so it is refused on save.
  expect(res.keys['']).toBe('');
  expect(res.keys['https://vimeo.com/12345678']).toBe('');
  expect(res.keys['https://www.youtube.com/watch?v=']).toBe('');
  expect(res.keys['not a url']).toBe('');
  expect(res.keys['https://www.youtube.com/']).toBe('');
});

test('a hand-typed trailer outlives a TMDB refresh', { tag: '@local' }, () => {
  test.skip(!fixtureAvailable, FIXTURE_SKIP);
  const res = wp('manual');
  expect(res.error, res.error).toBeUndefined();

  // Baseline: an unlocked hand-set trailer is exactly what a refresh throws
  // away, which is why the Compose field has to lock what it writes.
  expect(res.unlocked.key).toBe('');
  expect(res.unlocked.over).toBe('Playwright overview');

  // Compose takes a youtu.be link and stores the canonical watch URL.
  expect(res.saved.warning).toBe('');
  expect(res.saved.meta.key).toBe('dfeUzm6KF4g');
  expect(res.saved.meta.url).toBe('https://www.youtube.com/watch?v=dfeUzm6KF4g');
  expect(res.saved.meta.site).toBe('YouTube');
  expect(res.saved.meta.name).toBe('Playwright Manual');
  expect(res.saved.meta.locks).toEqual(
    expect.arrayContaining(['cf_trailer_url', 'cf_trailer_key', 'cf_trailer_site', 'cf_trailer_name'])
  );

  // The next refresh ran (it rewrote the overview) but left the trailer alone.
  expect(res.survived.over).toBe('Playwright second pass');
  expect(res.survived.key).toBe('dfeUzm6KF4g');
  expect(res.survived.url).toBe('https://www.youtube.com/watch?v=dfeUzm6KF4g');
  expect(res.survived.site).toBe('YouTube');
  expect(res.survived.name).toBe('Playwright Manual');

  // A link the player cannot use is refused, and the trailer is left alone.
  expect(res.rejected.warning).toMatch(/YouTube/);
  expect(res.rejected.meta.key).toBe('dfeUzm6KF4g');
  expect(res.rejected.meta.url).toBe('https://www.youtube.com/watch?v=dfeUzm6KF4g');

  // A bare video id counts too, and lands as a canonical watch URL.
  expect(res.bare.warning).toBe('');
  expect(res.bare.meta.key).toBe('bareKey12345');
  expect(res.bare.meta.url).toBe('https://www.youtube.com/watch?v=bareKey12345');

  // Emptying the field is a deliberate removal, and the lock stays behind.
  expect(res.cleared.meta.key).toBe('');
  expect(res.cleared.meta.url).toBe('');
  expect(res.cleared.meta.site).toBe('');
  expect(res.cleared.meta.locks).toEqual(expect.arrayContaining(['cf_trailer_key']));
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

  // Where the player sits relative to the viewport, the search bar it rides
  // under, and the column the writeup is set in -- the rects the float test
  // reads after every scroll.
  async function playerBox(page) {
    return page.evaluate(() => {
      const hero = document.querySelector('.poster-hero[data-trailer]');
      const bar = document.querySelector('.navigation-outer-wrapper');
      const box = hero.getBoundingClientRect();
      const column = hero.parentElement.getBoundingClientRect();
      return {
        top: Math.round(box.top),
        left: Math.round(box.left),
        right: Math.round(box.right),
        bottom: Math.round(box.bottom),
        width: Math.round(box.width),
        height: Math.round(box.height),
        barBottom: bar ? Math.round(bar.getBoundingClientRect().bottom) : 0,
        column: {
          left: Math.round(column.left),
          right: Math.round(column.right),
          width: Math.round(column.width),
        },
        scrollY: Math.round(window.scrollY),
        viewport: { width: window.innerWidth, height: window.innerHeight },
        // The layout viewport: a page wider than the screen (this one is, on a
        // phone) makes innerWidth wider than the box the window is measured
        // against.
        layoutWidth: document.documentElement.clientWidth,
      };
    });
  }

  // The float update rides a scroll frame, so assertions wait for the window to
  // settle directly under the bar instead of racing the next animation frame.
  async function tuckedUnderBar(page) {
    await expect
      .poll(async () => {
        const box = await playerBox(page);
        return Math.abs(box.top - (box.barBottom + 10));
      })
      .toBeLessThanOrEqual(1);
    return playerBox(page);
  }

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

    // The player starts in the hero, with the window toggle at hand.
    await expect(hero).toHaveCSS('position', 'relative');
    const toggle = page.getByRole('button', { name: 'Float trailer' });
    await expect(toggle).toHaveAttribute('aria-pressed', 'false');
    // An icon, not a word: the wording lives on the label for screen readers.
    await expect(toggle).toHaveText('');
    await expect(toggle.locator('svg')).toBeVisible();
  });

  test('floats the player under the search bar as the page scrolls', { tag: '@anonymous' }, async ({ page }) => {
    test.skip(!fixtureAvailable, FIXTURE_SKIP);
    await page.route(/youtube(-nocookie)?\.com/, (route) => route.abort());
    await page.goto(movie.path);
    await page.locator('.movie-trailer-play').click();

    const hero = page.locator('.poster-hero[data-trailer]');
    const inlineHeight = await hero.evaluate((el) => Math.round(el.getBoundingClientRect().height));
    await page.getByRole('button', { name: 'Float trailer' }).click();

    await expect(hero).toHaveClass(/is-floating/);
    await expect(hero).toHaveCSS('position', 'fixed');
    const dock = page.getByRole('button', { name: 'Dock trailer' });
    await expect(dock).toHaveAttribute('aria-pressed', 'true');
    await expect(dock.locator('svg')).toBeVisible();

    // The hero's place stays open in the page, at the height it held inline, so
    // the writeup does not jump up under a reader who presses Float.
    const slot = page.locator('.movie-trailer-slot');
    await expect(slot).toHaveCount(1);
    expect(await slot.evaluate((el) => Math.round(el.getBoundingClientRect().height))).toBe(
      inlineHeight
    );

    // Parked directly under the bar, inside the column the writeup is set in:
    // never over the page's gutter, whatever the screen width.
    const parked = await tuckedUnderBar(page);
    expect(parked.bottom).toBeLessThanOrEqual(parked.viewport.height);
    expect(parked.left).toBeGreaterThanOrEqual(parked.column.left);
    expect(parked.right).toBeLessThanOrEqual(parked.column.right);
    if (parked.layoutWidth > 720) {
      // A small window against the column's right edge, clear of the middle of
      // the writing.
      expect(parked.width).toBeLessThan(parked.viewport.width / 2);
      expect(parked.right).toBe(parked.column.right);
    } else {
      // A phone gets the column's own width, no more.
      expect(parked.width).toBe(parked.column.width);
    }

    // Scroll down: the bar sticks to the top and the window follows it, still
    // under the bar rather than sliding away with the poster.
    await page.evaluate(() => window.scrollTo(0, 900));
    const scrolled = await tuckedUnderBar(page);
    expect(scrolled.scrollY).toBeGreaterThan(800);
    expect(scrolled.barBottom).toBeLessThan(120);
    expect(scrolled.top).toBeLessThan(parked.top);

    // Further down the writeup it stays exactly where it was put.
    await page.evaluate(() => window.scrollTo(0, 1700));
    const later = await tuckedUnderBar(page);
    expect(later.scrollY).toBeGreaterThan(1600);
    expect(later.top).toBe(scrolled.top);

    // Dock puts the player back in the page, in its own slot near the top.
    await dock.click();
    await expect(hero).not.toHaveClass(/is-floating/);
    await expect(hero).toHaveCSS('position', 'relative');
    await expect(slot).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Float trailer' })).toHaveAttribute(
      'aria-pressed',
      'false'
    );
    expect((await playerBox(page)).top).toBeLessThan(0);

    // Escape docks it too, the way a lightbox closes.
    await page.getByRole('button', { name: 'Float trailer' }).click();
    await expect(hero).toHaveClass(/is-floating/);
    await page.keyboard.press('Escape');
    await expect(hero).not.toHaveClass(/is-floating/);
    await expect(slot).toHaveCount(0);
  });
});
