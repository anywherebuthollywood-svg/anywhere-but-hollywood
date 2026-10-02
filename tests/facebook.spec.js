const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { openFirstWriteup } = require('./support/nav');

const PASSWORD = 'Local-playwright-1';
const ADMIN = 'abhplayadmin';

function wp(action = 'copy', file = 'facebook.php') {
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
      `/www/kinsta/public/anywherebuthollywood/tests/support/${file}`,
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

async function signIn(page) {
  const admin = wp('ensure', 'admin.php');
  if (admin.error) {
    throw new Error(admin.error);
  }
  await page.context().clearCookies();
  await page.goto('/login/');
  await page.locator('#user_login').fill(ADMIN, { force: true });
  await page.locator('#user_pass').fill(PASSWORD, { force: true });
  await page.getByRole('button', { name: 'Sign in' }).click();
  try {
    await page.waitForURL((url) => {
      const href = url.toString();
      return href.includes('confirm_admin_email') || !href.includes('/login');
    }, { timeout: 20_000 });
  } catch (err) {
    const loginError = page.locator('#login_error');
    if (await loginError.count()) {
      throw new Error(await loginError.innerText());
    }
    throw err;
  }
  if (page.url().includes('confirm_admin_email')) {
    await page.getByRole('link', { name: 'Remind me later' }).click();
    await page.waitForURL((url) => !url.toString().includes('/login'));
  }
  await expect(page).not.toHaveURL(/\/login\/?/);
}

test.describe('facebook traffic copy', () => {
  test.describe.configure({ mode: 'serial' });

  test('a blank first comment names the film and tags the site link', () => {
    const check = wp('copy');
    if (check.error) {
      throw new Error(check.error);
    }
    const offer = check.has_trailer
      ? 'Trailer, viewing options, and personal watchlist'
      : 'Viewing options and personal watchlist';
    expect(check.heading).toBe(`${offer} for ${check.label}:`);
    expect(check.first).toBe(`${check.heading}\n\n${check.click}`);
    expect(check.click).toContain('https://anywherebuthollywood.com/');
    expect(check.click).toContain('utm_source=facebook');
    expect(check.click).toContain('utm_medium=social');
    expect(check.click).toContain('utm_campaign=page_post');
    expect(check.click).toContain('utm_content=first_comment');
    expect(check.footer).toBe(`--\n${offer} — first comment.`);
    expect(check.footer).not.toContain('anywherebuthollywood.com');
    expect(check.first_is_page).toBe(true);
    expect(check.post_has_site).toBe(false);
    expect(check.custom_got_link).toBe(true);
    expect(check.custom_kept_one).toBe(true);
    expect(check.old_first_is_page).toBe(true);
  });

  test('an empty disc listing uses where-to-watch copy', () => {
    const check = wp('copy');
    if (check.error) {
      throw new Error(check.error);
    }
    if (!check.empty || !check.empty.id) {
      throw new Error('Need a published movie with no disc editions.');
    }
    expect(check.empty.has_discs).toBe(false);
    const emptyOffer = check.empty.has_trailer
      ? 'Trailer, viewing options, and personal watchlist'
      : 'Viewing options and personal watchlist';
    expect(check.empty.heading).toBe(`${emptyOffer} for ${check.empty.label}:`);
    expect(check.empty.first).toBe(`${check.empty.heading}\n\n${check.empty.click}`);
    expect(check.empty.click).toContain('utm_content=first_comment');
  });

  test('movie pages unfurl as the film on anywherebuthollywood.com', async ({ page }) => {
    const check = wp('copy');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.og_host).toBe('anywherebuthollywood.com');
    expect(check.og_title).toBe(check.label);
    expect(check.og_image_https).toBe(true);
    expect(check.og_image_is_logo).toBe(false);
    if (check.og_image_is_ours === false && check.og_image_is_tmdb !== true) {
      throw new Error('Share image should be a writeup still on anywherebuthollywood.com or a TMDB CDN poster. Got ' + check.og_image);
    }

    await openFirstWriteup(page);
    const og = await page.evaluate(() => {
      const prop = (name) => {
        const el = document.querySelector(`meta[property="${name}"]`);
        return el ? el.getAttribute('content') : '';
      };
      return {
        title: prop('og:title'),
        url: prop('og:url'),
        image: prop('og:image'),
        type: prop('og:type'),
      };
    });
    expect(og.type).toBe('video.movie');
    expect(og.title).toMatch(/\(\d{4}\)$/);
    expect(og.url).toContain('https://anywherebuthollywood.com/');
    expect(og.image).toMatch(/^https:\/\//);
    expect(og.image).not.toMatch(/logo|cameraguy/i);
  });

  test('the movie editor has a Facebook thread reply to copy', async ({ page }) => {
    const admin = wp('ensure', 'admin.php');
    if (admin.error) {
      throw new Error(admin.error);
    }
    const check = wp('copy');
    if (check.error) {
      throw new Error(check.error);
    }
    await signIn(page);
    await page.goto(`/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=${check.id}`, { waitUntil: 'domcontentloaded' });
    const reply = page.locator('#abh_fb_page_reply');
    await expect(reply).toBeVisible();
    await expect(reply).toHaveValue(new RegExp('utm_content=thread_reply'));
    await expect(page.locator('#abh_fb_first_comment')).toHaveAttribute('placeholder', check.heading);
    await expect(page.getByRole('button', { name: 'Copy reply' })).toBeVisible();
    await expect(page.getByText('Paste this under a comment asking where to watch')).toBeVisible();
  });

  test('clearing a test Facebook link keeps the schedule', () => {
    const check = wp('retract');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.linked_after).toBe(false);
    expect(check.url_after).toBe('');
    expect(check.comment_after).toBe('');
    expect(check.hold_after).toBeGreaterThan(Math.floor(Date.now() / 1000));
    expect(check.when_live).toBe('1');
    expect(check.post_time).toBe('2026-10-09T22:30:00+0000');
    expect(check.keys).toContain('abh_fb_post_id');
    expect(check.keys).not.toContain('abh_fb_push_when_live');
    expect(check.keys).not.toContain('abh_writeup_hold_until');
  });

  test('compose can take down a test Facebook post', async ({ page }) => {
    const admin = wp('ensure', 'admin.php');
    if (admin.error) {
      throw new Error(admin.error);
    }
    const seed = wp('seed-retract');
    if (seed.error) {
      throw new Error(seed.error);
    }
    try {
      await signIn(page);
      await page.goto(`/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=${seed.id}`, {
        waitUntil: 'domcontentloaded',
      });
      const takeDown = page.getByRole('button', { name: 'Take down Facebook post' });
      await expect(takeDown).toBeVisible();
      page.once('dialog', (dialog) => dialog.accept());
      await takeDown.click();
      await expect(page.getByText('Took down the Facebook post')).toBeVisible();
      await expect(takeDown).toHaveCount(0);
    } finally {
      wp('cleanup-retract');
    }
  });

  test('Facebook outbound stays off Live', () => {
    const check = wp('outbound');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.is_live).toBe(false);
    expect(check.allowed).toBe(false);
    expect(check.can_push).toBe(false);
    expect(check.cleared).toBe(true);
    expect(check.deleted).toBe(false);
    expect(check.warning).toMatch(/turned off/i);
    expect(check.linked_after).toBe(false);
  });

  test('a second Facebook publish waits for the lock', () => {
    const check = wp('lock');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.first).toBe(true);
    expect(check.second).toBe(false);
    expect(check.stale).toBe(true);
  });

  test('go-live skips Facebook when a leftover post id is set', () => {
    const check = wp('go-live-skip');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.skipped.post_id).toBe('TEST_POST_ID');
    expect(check.skipped.when_live).toBe('');
    expect(check.skipped.push_error).toBe('');
    expect(check.tried.post_id).toBe('');
    expect(check.tried.when_live).toBe('');
    expect(check.tried.push_error).toMatch(/turned off/i);
  });

  test('share images prefer a writeup still over TMDB, otherwise CDN', () => {
    const check = wp('og-prefer');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.still_wins || check.cdn_fallback).toBe(true);
    if (check.still) {
      expect(check.still.is_logo).toBe(false);
      if (check.still.is_ours) {
        expect(check.still.is_tmdb).toBe(false);
        expect(check.still.url).toMatch(/^https:\/\/anywherebuthollywood\.com\//);
      } else {
        expect(check.still.is_tmdb).toBe(true);
        expect(check.still.url).toMatch(/image\.tmdb\.org/);
      }
    }
    if (check.cdn) {
      expect(check.cdn.is_tmdb).toBe(true);
      expect(check.cdn.is_logo).toBe(false);
      expect(check.cdn.url).toMatch(/image\.tmdb\.org/);
    }
  });
});
