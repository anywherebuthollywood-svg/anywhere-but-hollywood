const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { clickFeaturedPoster, newAbhContext, openFirstWriteup } = require('./support/nav');

const FBIA_UA =
  'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/10.0;]';

async function guestLibrary(page) {
  return page.evaluate(() => {
    try {
      return JSON.parse(localStorage.getItem('abh_guest_library') || '{}');
    } catch (err) {
      return {};
    }
  });
}

function relatedTmdbCheck() {
  const output = execFileSync(
    'docker',
    [
      'exec',
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval',
      '$out=array("ok"=>false,"reason"=>"no shared director pair"); $q=new WP_Query(array("post_type"=>"movie","post_status"=>"publish","posts_per_page"=>400,"fields"=>"ids","meta_query"=>array(array("key"=>"abh_editorial","value"=>"","compare"=>"!=")))); $by=array(); foreach($q->posts as $id){ if(function_exists("abh_claude_related_is_on_site") && !abh_claude_related_is_on_site($id)) continue; $fp=abh_movie_related_fingerprint($id); foreach(array_keys($fp["directors"]) as $d){ $by[$d][]=(int)$id; } } foreach($by as $dir=>$group){ $group=array_values(array_unique($group)); if(count($group)<2) continue; $source=$group[0]; $peer=$group[1]; $tmdb=abh_movie_related_tmdb_ids($source,array($source=>true),12); $out=array("ok"=>in_array($peer,$tmdb,true),"source"=>get_the_title($source),"peer"=>get_the_title($peer),"director"=>$dir); if($out["ok"]) break; } echo "\nABH_JSON:" . wp_json_encode($out) . "\n";',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

function relatedProbe(action) {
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
      '/www/kinsta/public/anywherebuthollywood/tests/support/related.php',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

test.describe('facebook visit landing', () => {
  test('a guest rating stays on reload', { tag: '@anonymous' }, async ({ page }) => {
    await openFirstWriteup(page);
    const tmdb = await page.locator('.abh-guest-log').getAttribute('data-tmdb');
    expect(tmdb).toMatch(/^\d+$/);

    await expect(page.getByRole('button', { name: 'Save with notes' })).toBeVisible();
    await page.getByRole('radio', { name: '4 stars' }).click();
    await expect(page.getByRole('button', { name: 'I Watched This' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByRole('radio', { name: '4 stars' })).toHaveAttribute('aria-checked', 'true');
    await expect(page.locator('.abh-guest-keep')).toContainText('Saved on this device');

    const stored = await guestLibrary(page);
    expect(stored[tmdb]).toMatchObject({ watched: true, rating: 4 });
    // The guest progress strip needs the poster to keep its first slot filled
    // across a reload, so the stored row carries it alongside the rating.
    expect(stored[tmdb].poster).toMatch(/^https:\/\/image\.tmdb\.org\//);

    await page.reload();
    await expect(page.getByRole('button', { name: 'I Watched This' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByRole('radio', { name: '4 stars' })).toHaveAttribute('aria-checked', 'true');
    await expect(page.locator('.abh-guest-keep')).toBeVisible();
  });

  test('I Watched This is enough to keep a guest log', { tag: '@anonymous' }, async ({ page }) => {
    await openFirstWriteup(page);
    await page.getByRole('button', { name: 'I Watched This' }).click();
    await expect(page.getByRole('button', { name: 'I Watched This' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('.abh-guest-keep')).toBeVisible();
    await expect(page.getByRole('radio', { name: '4 stars' })).toHaveAttribute('aria-checked', 'false');

    await page.reload();
    await expect(page.getByRole('button', { name: 'I Watched This' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('.abh-guest-keep')).toBeVisible();
  });

  test('saved guest log offers a create-account prompt', { tag: '@anonymous' }, async ({ page }) => {
    await openFirstWriteup(page);
    await page.getByRole('radio', { name: '3 stars' }).click();
    await page.getByRole('button', { name: 'Create a free account' }).click();
    const prompt = page.locator('#abh-login-prompt');
    await expect(prompt).toBeVisible();
    await expect(prompt).toContainText('Keep your log');
    await expect(prompt.getByRole('link', { name: 'Join free' })).toBeVisible();
    await expect(prompt.getByRole('link', { name: 'Sign in with email' })).toBeVisible();
  });

  test('a guest can remove the picks saved on this device', { tag: '@anonymous' }, async ({ page }) => {
    await openFirstWriteup(page);
    const tmdb = await page.locator('.abh-guest-log').getAttribute('data-tmdb');
    await page.getByRole('radio', { name: '4 stars' }).click();
    await expect(page.locator('.abh-guest-clear')).toBeVisible();
    await expect(page.locator('.abh-guest-slot.is-filled')).toHaveCount(1);

    // The control asks before it throws the device log away.
    page.once('dialog', (dialog) => dialog.dismiss());
    await page.getByRole('button', { name: 'Remove picks' }).click();
    expect((await guestLibrary(page))[tmdb]).toMatchObject({ rating: 4 });

    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: 'Remove picks' }).click();

    await expect(page.getByRole('radio', { name: '4 stars' })).toHaveAttribute('aria-checked', 'false');
    await expect(page.getByRole('button', { name: 'I Watched This' })).toHaveAttribute('aria-pressed', 'false');
    await expect(page.locator('.abh-guest-clear')).toBeHidden();
    await expect(page.locator('.abh-guest-keep')).toBeHidden();
    await expect(page.locator('.abh-guest-slot.is-filled')).toHaveCount(0);
    await expect(page.locator('.abh-guest-meter-copy')).toHaveText('Rate 3 films and your recommendations are ready.');
    expect(await guestLibrary(page)).toEqual({});

    // Removed means removed: the picks do not come back on reload.
    await page.reload();
    await expect(page.getByRole('radio', { name: '4 stars' })).toHaveAttribute('aria-checked', 'false');
    await expect(page.locator('.abh-guest-keep')).toBeHidden();
  });

  test('the remove control follows a guest to a film they have not rated', { tag: '@anonymous' }, async ({ page }) => {
    await openFirstWriteup(page);
    await page.getByRole('button', { name: 'I Watched This' }).click();

    await page.goto('/');
    await clickFeaturedPoster(page.locator('.abh-front-featured .abh-home-recent-cell').nth(1));
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
    await page.waitForLoadState('domcontentloaded');

    // This page has no rating of its own, so the note names the picks above it
    // and still offers the way out of them.
    await expect(page.locator('.abh-guest-keep')).toContainText('Your picks are saved on this device.');
    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: 'Remove picks' }).click();
    await expect(page.locator('.abh-guest-keep')).toBeHidden();
    expect(await guestLibrary(page)).toEqual({});
  });

  test('more like this ranks shared TMDB directors ahead of recency', { tag: '@local' }, () => {
    const check = relatedTmdbCheck();
    expect(check.ok, `${check.source || ''} / ${check.peer || ''} (${check.director || check.reason || ''})`).toBe(true);
  });

  // The row used to top itself up from a `post_date DESC` query when the scored
  // list came up short, which is how a film posted that morning appeared under a
  // 1966 film it shared nothing with. These two checks pin the replacement: the
  // row is drawn from films that share an axis with the page it sits on, and a
  // short row stays short rather than reaching for whatever was published last.
  test('more like this never falls back on films that share nothing', { tag: '@local' }, () => {
    const check = relatedProbe('probe');
    const out = check.synthetic;

    expect(check.error).toBeUndefined();
    expect(out.stranger_in_row, `row: ${out.related.join(' | ')} / ${out.near.join(' | ')}`).toBe(false);
    expect(out.stranger_score).toBe(0);
    expect(out.neighbour_first, `row: ${out.related.join(' | ')}`).toBe(true);
    // A shared country and genre count for less across half a century than
    // across two years, which is what keeps a row in its own era.
    expect(out.same_era_score).toBeGreaterThan(out.later_era_score);
  });

  test('more like this keeps every catalog card a neighbour of its film', { tag: '@local' }, () => {
    const check = relatedProbe('catalog');

    expect(check.error).toBeUndefined();
    expect(check.checked).toBeGreaterThan(0);
    expect(check.violations, JSON.stringify(check.violations)).toEqual([]);
    for (const row of check.rows) {
      expect(row.count, `${row.title} row: ${row.cards.join(' | ')}`).toBeGreaterThan(0);
    }
  });

  test('more like this opens another writeup', { tag: '@anonymous' }, async ({ page }) => {
    await openFirstWriteup(page);
    const from = page.url();
    const title = (await page.locator('h1.movie-page-title').innerText()).trim();
    const card = page.locator('.abh-more-like-card a').first();
    await expect(card).toBeVisible();
    await card.click();
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
    expect(page.url()).not.toBe(from);
    await expect(page.locator('h1.movie-page-title')).toBeVisible();
    await expect(page.locator('h1.movie-page-title')).not.toHaveText(title);
    await expect(page.locator('.movie-editorial, .movie-overview').first()).toBeVisible();
  });

  test('facebook in-app browser shows open in browser and hides Google', { tag: '@anonymous' }, async ({ browser }, testInfo) => {
    const login = await newAbhContext(browser, testInfo);
    const loginPage = await login.newPage();
    await loginPage.goto('/login/');
    const googleOnLogin = await loginPage.locator('a.abh-google-login').count();
    await login.close();

    const fbia = await newAbhContext(browser, testInfo, {
      userAgent: FBIA_UA,
    });
    const page = await fbia.newPage();
    await openFirstWriteup(page);
    await expect(page.locator('body')).toHaveClass(/abh-is-fbia/);
    const banner = page.locator('.abh-fbia-banner');
    await expect(banner).toBeVisible();
    await expect(banner).toContainText('Google sign-in often fails inside Facebook');
    await expect(banner.getByRole('button', { name: 'Open in browser' })).toBeVisible();
    await expect(banner.getByRole('button', { name: 'Copy link' })).toBeVisible();
    await expect(page.locator('a.abh-google-login')).toHaveCount(0);

    await page.goto('/login/');
    await expect(page.locator('a.abh-google-login')).toHaveCount(0);
    if (googleOnLogin > 0) {
      await expect(page.getByRole('link', { name: 'Continue with Google' })).toHaveCount(0);
    }
    await fbia.close();
  });
});
