const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

function movieWithDisc() {
  const output = execFileSync(
    'docker',
    [
      'exec',
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval',
      '$discs = get_posts(array("post_type"=>"abh_disc","post_status"=>"publish","posts_per_page"=>1)); $movie = ($discs && $discs[0]->post_parent) ? get_post($discs[0]->post_parent) : null; echo "\nABH_JSON:" . wp_json_encode(array("url" => $movie ? get_permalink($movie) : "")) . "\n";',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

test('category pages list movies', async ({ page }) => {
  for (const slug of ['cult', 'independent', 'international']) {
    await page.goto(`/movies/${slug}/`);
    await expect(page).toHaveTitle(new RegExp(slug, 'i'));
    await expect(page.locator('#primary article.type-movie').first()).toBeVisible();
  }
});

test('the about page loads', async ({ page }) => {
  await page.goto('/about/');
  await expect(page).toHaveTitle(/About/);
  await expect(page.getByRole('heading', { name: 'About', level: 1 })).toBeVisible();
});

test('movie pages have share buttons', async ({ page }) => {
  const movie = movieWithDisc();
  expect(movie.url).toContain('/movie/');
  await page.goto(movie.url);
  const share = page.locator('.abh-movie-share');
  await expect(share).toBeVisible();
  await expect(share.getByRole('link', { name: 'Facebook' })).toBeVisible();
  await expect(share.getByRole('button', { name: 'Instagram' })).toBeVisible();
  await expect(share.getByRole('link', { name: 'X' })).toBeVisible();
});

test('numeric movie urls redirect to the pretty slug', async ({ page, request }) => {
  const output = execFileSync(
    'docker',
    [
      'exec',
      '-e',
      'ABH_TEST_ACTION=pretty-slug',
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval-file',
      '/www/kinsta/public/anywherebuthollywood/tests/support/facebook.php',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  const movie = JSON.parse(line.slice('ABH_JSON:'.length));
  if (movie.error) {
    throw new Error(movie.error);
  }
  const numeric = `/movie/${movie.tmdb}/`;
  const pretty = `/movie/${movie.slug}/`;
  const response = await request.get(numeric, { maxRedirects: 0 });
  expect(response.status()).toBe(301);
  expect(response.headers().location).toMatch(new RegExp(`${pretty.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}?$`));
  await page.goto(numeric);
  await expect(page).toHaveURL(new RegExp(`${pretty.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}?$`));
});

test('a movie with discs shows physical media', async ({ page }) => {
  const movie = movieWithDisc();
  expect(movie.url).toContain('/movie/');
  await page.goto(movie.url);
  const watch = page.locator('.movie-page-watch');
  await expect(watch).toBeVisible();
  await expect(watch.locator('#abh-discs')).toBeVisible();
  await expect(watch).toContainText('Where to Watch');
  await expect(page.locator('.abh-disc-list .abh-disc-format').first()).toBeVisible();
  await expect(page.locator('.abh-discs-empty')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Sign In to Add a Release' })).toHaveCount(0);
  await expect(page.locator('details.abh-disc-add')).toHaveCount(0);
  const discsBeforeWriteup = await page.evaluate(() => {
    const watchEl = document.querySelector('.movie-page-watch');
    const writeupEl = document.querySelector('.movie-editorial, .movie-overview');
    if (!watchEl || !writeupEl) return false;
    return !!(watchEl.compareDocumentPosition(writeupEl) & Node.DOCUMENT_POSITION_FOLLOWING);
  });
  expect(discsBeforeWriteup).toBe(true);
});
