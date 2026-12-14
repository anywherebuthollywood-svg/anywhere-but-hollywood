const { test, expect } = require('@playwright/test');
const { expectNoStaffEditLinks, openFirstWriteup, openMyLibrary } = require('./support/nav');
const { mailBodies, waitForMail } = require('./support/mail');
const { execFileSync } = require('node:child_process');

function clearContactRateLimit() {
  execFileSync(
    'docker',
    [
      'exec',
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval',
      'global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \\"%abh_contact_%\\"");',
    ],
    { stdio: 'ignore' }
  );
}

test('homepage lists movie writeups', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  await expect(page).toHaveTitle(/Anywhere But Hollywood/);

  const movies = page.locator('.abh-front-featured .abh-home-recent-cell');
  await expect(movies.first()).toBeVisible();
  expect(await movies.count()).toBe(6);
  await expect(page.locator('#primary article.type-post')).toHaveCount(0);
  expect(await movies.first().locator('a[href*="/movie/"]').first().getAttribute('href')).toMatch(/\/movie\//);
  await expect(movies.first().locator('.abh-icon-btn')).toHaveCount(4);
});

test('guest picks open the movie on the first tap', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  const cover = page.locator('.abh-shelf.is-picks[data-picks-guest="1"] .abh-shelf-pick.is-picks-now a.abh-shelf-cover-link');
  await expect(cover).toBeVisible();
  await cover.evaluate((el) => el.scrollIntoView({ block: 'center', inline: 'nearest' }));
  const coarse = await page.evaluate(
    () => window.matchMedia('(hover: none)').matches || window.matchMedia('(pointer: coarse)').matches
  );
  if (coarse) {
    await cover.tap();
  } else {
    await cover.click();
  }
  await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
  await expect(page.locator('.abh-shelf-pick.is-picks-now.is-picks-peek')).toHaveCount(0);
});

test('homepage shows sample streaming pills for guests', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  const row = page.locator('.abh-home-services');
  await expect(row).toBeVisible();
  await expect(row).toHaveClass(/is-sample/);
  expect(await row.locator('.abh-home-services-chip.is-sample').count()).toBeGreaterThan(3);
  await expect(row.locator('.abh-home-empty-cta')).toHaveText('Choose your services');
});

test('homepage shows a sample pinboard for guests', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  const row = page.locator('.abh-home-pinboard');
  await expect(row).toBeVisible();
  await expect(row).toHaveClass(/is-sample/);
  await expect(row.locator('.abh-home-pinboard-empty')).toHaveCount(0);
  expect(await row.locator('.abh-profile-pin').count()).toBeGreaterThan(3);
  await expect(row.locator('.abh-home-empty-copy')).toContainText('editable collection of stills');
  await expect(row.locator('.abh-home-empty-cta')).toHaveText('Join free');
  await row.locator('a.abh-home-pinboard-hit').click({ force: true });
  const prompt = page.locator('#abh-login-prompt');
  await expect(prompt).toBeVisible();
  await expect(prompt.locator('#abh-login-title')).toHaveText('Join free');
});

test('homepage Someday and Saw posters ask guests to join', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  const prompt = page.locator('#abh-login-prompt');
  const notes = {
    '.abh-home-recent-stack': 'Films you mean to watch',
    '.abh-home-recent-saw': 'Films you have already watched',
  };
  for (const [row, note] of Object.entries(notes)) {
    const section = page.locator(row);
    await expect(section).toHaveClass(/is-sample/);
    await expect(section.locator('.abh-home-empty-copy')).toContainText(note);
    await expect(section.locator('.abh-home-empty-cta')).toHaveText('Join free');
    const poster = section.locator('.abh-home-recent-cell:not(.is-empty)').first();
    await expect(poster).toHaveClass(/abh-login-gate/);
    await poster.scrollIntoViewIfNeeded();
    await poster.click({ force: true, position: { x: 12, y: 24 } });
    await expect(prompt).toBeVisible();
    await expect(prompt.locator('#abh-login-title')).toHaveText('Join free');
    await prompt.locator('.abh-confirm-close').click();
    await expect(prompt).toBeHidden();
  }
  await expect(page).toHaveURL(/\/$/);
});

test.describe('movie writeup', { tag: '@anonymous' }, () => {
  test.beforeEach(async ({ page }) => {
    await openFirstWriteup(page);
  });

  test('shows the film, poster, writeup, and comments', async ({ page }) => {
    await expect(page.locator('h1.movie-page-title')).toBeVisible();
    // The hero bar prints the year bare beside the title; the cards that still
    // carry the old heading print it in brackets. Either way it is the year.
    await expect(page.locator('.movie-year')).toHaveText(/\(?\d{4}\)?/);
    await expect(page.locator('.poster-hero img:not(.poster-hero-blur)')).toBeVisible();
    await expect(page.locator('.movie-editorial, .movie-overview').first()).toBeVisible();
    await expect(page.locator('.abh-comment-login')).toContainText('Join free');
  });

  test('expands more credits', async ({ page }) => {
    const details = page.locator('details.movie-credits-more');
    await expect(details.locator('summary')).toHaveText('More credits');
    await details.locator('summary').click();
    await expect(details).toHaveJSProperty('open', true);
    await expect(details.locator('.movie-page-credits--more')).toBeVisible();
  });

  test('names the director in the credits', async ({ page }) => {
    // The hero line prints the director's name with no label on it, so the
    // credits are the only place a reader is told what the name is. Every other
    // hand on the film is labelled there, and this one was not.
    const primary = page.locator('.movie-page-credits').first();
    await expect(primary.locator('dt').first()).toHaveText('Directed by');
    await expect(primary.locator('dd').first()).not.toBeEmpty();
  });

  test('guest nudges send a logged-out visitor to join', async ({ page }) => {
    const someday = page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Add to Someday Stack', exact: true });
    await expect(someday).toBeVisible();
    await someday.click();
    // A coarse pointer spends the first tap showing the journal tip.
    const coarse = await page.evaluate(() => window.matchMedia('(hover: none)').matches || window.matchMedia('(pointer: coarse)').matches);
    if (coarse) {
      await page.waitForTimeout(450);
      await someday.click();
    }
    const prompt = page.locator('#abh-login-prompt');
    await expect(prompt).toBeVisible();
    await prompt.getByRole('link', { name: 'Join free' }).click();
    await expect(page).toHaveURL(/\/register\/?/);
  });

  test('leads with watch options, guest join nudges, and more like this', async ({ page }) => {
    const watch = page.locator('.movie-page-avail');
    const editorial = page.locator('.movie-editorial, .movie-overview').first();
    await expect(watch).toBeVisible();
    const film = (await page.locator('h1.movie-page-title').innerText()).replace(/\s+/g, ' ').trim();
    await expect(page.locator('.movie-page-avail > .abh-justwatch-title')).toHaveText(`How to see ${film}`);
    await expect(page.locator('.movie-page-hero-mine.is-guest')).toBeVisible();
    await expect(watch).toContainText('Streaming');
    await expect(editorial).toBeVisible();
    await expect(page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Add to Someday Stack', exact: true })).toBeVisible();
    await expect(page.locator('.abh-fbia-banner')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'I Watched This' })).toHaveCount(0);
    await expect(page.getByRole('radiogroup', { name: 'Rate this movie' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Sign In to Add a Release' })).toHaveCount(0);
    await expect(page.locator('details.abh-disc-add')).toHaveCount(0);
    await expect(page.locator('.abh-more-like')).toBeVisible();
    await expect(page.locator('.abh-more-like-card a').first()).toBeVisible();
  });
});

test('my library sends a logged-out visitor to sign in', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  await openMyLibrary(page);
  await expect(page).toHaveURL(/\/login\/?/);
  expect(decodeURIComponent(page.url())).toContain('/library');
});

test('login page is served at /login and wp-login.php redirects there', { tag: '@anonymous' }, async ({ page, request }) => {
  const redirect = await request.get('/wp-login.php', { maxRedirects: 0 });
  expect(redirect.status()).toBe(302);
  expect(redirect.headers().location).toMatch(/\/login\/?$/);

  await page.goto('/login/');
  await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible();
  await expect(page.locator('#user_login')).toBeVisible();
  await expect(page.locator('#user_pass')).toBeVisible();
});

test('register page shows the account form', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/register/');
  await expect(page).toHaveTitle(/Register/);
  await expect(page.locator('.abh-register .abh-login-title')).toHaveText('Join free');
  await expect(page.locator('.abh-register .abh-login-copy').first()).toContainText('Build your personal library with notes and viewing dates');
  await expect(page.getByLabel('Username')).toBeVisible();
  await expect(page.getByLabel('Email')).toBeVisible();
  await expect(page.getByLabel('Password', { exact: true })).toBeVisible();
  await expect(page.getByLabel('Confirm password')).toBeVisible();
});

test('contact form rejects empty input, drops the honeypot, and accepts a real message', { tag: '@local' }, async ({ page }) => {
  test.setTimeout(60_000);
  const token = `playwright-contact-${Date.now()}`;

  clearContactRateLimit();
  await page.goto('/contact/');
  await page.getByRole('button', { name: 'Send message' }).click();
  await expect(page.locator('.abh-contact-error')).toContainText('Please fill in your name, a valid email, and a message.');

  clearContactRateLimit();
  await page.goto('/contact/');
  await page.locator('input[name="abh_website"]').evaluate((input) => {
    input.value = 'https://spam.example';
  });
  await page.locator('#abh_name').fill('Playwright');
  await page.locator('#abh_email').fill('playwright@example.com');
  await page.locator('#abh_message').fill(`Honeypot ${token}`);
  await page.getByRole('button', { name: 'Send message' }).click();
  await expect(page.locator('.abh-contact-success')).toContainText('your message is on its way');
  const afterHoneypot = await mailBodies();
  expect(afterHoneypot.some((body) => body.includes(`Honeypot ${token}`))).toBe(false);

  clearContactRateLimit();
  await page.goto('/contact/');
  await page.locator('#abh_name').fill('Playwright');
  await page.locator('#abh_email').fill('playwright@example.com');
  await page.locator('#abh_subject').fill('Local test');
  await page.locator('#abh_message').fill(`Hello from ${token}`);
  await page.getByRole('button', { name: 'Send message' }).click();
  await expect(page.locator('.abh-contact-success')).toContainText('your message is on its way');

  // The local mail catcher exposes messages in batches, so allow a real budget.
  const delivered = await waitForMail((body) => body.includes(`Hello from ${token}`));
  expect(delivered).toBe(true);
});

test('legacy paths redirect', { tag: '@anonymous' }, async ({ request }) => {
  const cases = [
    ['/about-us/', '/about/'],
    ['/my-library/', '/library/'],
    ['/library-2/', '/library/'],
    ['/blog-2/', '/blog/'],
  ];
  for (const [from, to] of cases) {
    const response = await request.get(from, { maxRedirects: 0 });
    expect(response.status()).toBe(301);
    expect(response.headers().location).toMatch(new RegExp(`${to}$`));
  }
});

test('blog lists posts and one post opens', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/blog/');
  await expect(page.getByRole('heading', { level: 1, name: 'Blog' })).toBeVisible();
  const cards = page.locator('#primary article.abh-blog-card');
  await expect(cards.first()).toBeVisible();
  expect(await page.locator('#primary article.type-movie').count()).toBe(0);

  await cards.first().locator('h2 a').click();
  await expect(page.locator('h1.entry-title')).toBeVisible();
  await expect(page.locator('h1.entry-title')).not.toHaveText('Blog');
  const body = await page.locator('#primary .entry-content').innerText();
  expect(body.trim().length).toBeGreaterThan(40);
});

test.describe('staff edit links stay off guest pages', { tag: '@anonymous' }, () => {
  test('homepage', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('button', { name: 'Admin' })).toHaveCount(0);
    await expectNoStaffEditLinks(page);
  });

  test('writeup', async ({ page }) => {
    await openFirstWriteup(page);
    await expect(page.getByRole('button', { name: 'Admin' })).toHaveCount(0);
    await expectNoStaffEditLinks(page);
  });

  test('about page', async ({ page }) => {
    await page.goto('/about/');
    await expect(page.getByRole('heading', { name: 'About', level: 1 })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Admin' })).toHaveCount(0);
    await expectNoStaffEditLinks(page);
  });

  test('blog post', async ({ page }) => {
    await page.goto('/blog/');
    await page.locator('#primary article.abh-blog-card h2 a').first().click();
    await expect(page.locator('h1.entry-title')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Admin' })).toHaveCount(0);
    await expectNoStaffEditLinks(page);
  });

  test('category archive', async ({ page }) => {
    await page.goto('/movies/cult/');
    await expect(page).toHaveURL(/\/movies\/cult\/?$/);
    await expect(page).toHaveTitle(/cult/i);
    await expect(page.getByRole('button', { name: 'Admin' })).toHaveCount(0);
    await expectNoStaffEditLinks(page);
  });
});

test('unknown urls return a not found page', { tag: '@anonymous' }, async ({ page }) => {
  const response = await page.goto('/this-page-does-not-exist-abh/');
  expect(response.status()).toBe(404);
  await expect(page.getByRole('heading', { level: 1 })).toContainText(/can.t be found/i);
});
