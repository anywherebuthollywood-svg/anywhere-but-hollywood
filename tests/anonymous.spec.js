const { test, expect } = require('@playwright/test');
const { expectNoStaffEditLinks, openFirstWriteup, openMyLibrary } = require('./support/nav');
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

async function mailhogBodies() {
  const response = await fetch('http://127.0.0.1:15400/api/v2/messages');
  const data = await response.json();
  return (data.items || []).map((item) => item.Content?.Body || '');
}

test('homepage lists movie writeups', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  await expect(page).toHaveTitle(/Anywhere But Hollywood/);

  const movies = page.locator('#primary article.type-movie');
  await expect(movies.first()).toBeVisible();
  expect(await movies.count()).toBeGreaterThan(0);
  await expect(page.locator('#primary article.type-post')).toHaveCount(0);
  await expect(movies.first().locator('h2.entry-title')).toBeVisible();
  expect(await movies.first().locator('a[href*="/movie/"]').count()).toBeGreaterThan(0);
});

test.describe('movie writeup', { tag: '@anonymous' }, () => {
  test.beforeEach(async ({ page }) => {
    await openFirstWriteup(page);
  });

  test('shows the film, poster, writeup, and comments', async ({ page }) => {
    await expect(page.locator('h1.movie-page-title')).toBeVisible();
    await expect(page.locator('.movie-year')).toHaveText(/\(\d{4}\)/);
    await expect(page.locator('.poster-hero img:not(.poster-hero-blur)')).toBeVisible();
    await expect(page.locator('.movie-editorial, .movie-overview').first()).toBeVisible();
    await expect(page.locator('.abh-comment-login')).toContainText('Sign in to join the discussion');
  });

  test('expands more credits', async ({ page }) => {
    const details = page.locator('details.movie-credits-more');
    await expect(details.locator('summary')).toHaveText('More Credits');
    await details.locator('summary').click();
    await expect(details).toHaveJSProperty('open', true);
    await expect(details.locator('.movie-page-credits--more')).toBeVisible();
  });

  test('save with notes asks a logged-out visitor to sign in', async ({ page }) => {
    await expect(page.getByRole('button', { name: 'Add to Library' })).toHaveCount(0);
    await page.getByRole('button', { name: 'Save with notes' }).click();
    const prompt = page.locator('#abh-login-prompt');
    await expect(prompt).toBeVisible();
    await expect(prompt).toContainText('Save with notes');
    await prompt.getByRole('link', { name: 'Sign in with email' }).click();
    await expect(page).toHaveURL(/\/login\/?/);
  });

  test('leads with watch options, a guest log, and more like this', async ({ page }) => {
    const watch = page.locator('.movie-page-watch');
    const editorial = page.locator('.movie-editorial, .movie-overview').first();
    await expect(watch).toBeVisible();
    await expect(watch).toContainText('Where to Watch');
    await expect(editorial).toBeVisible();
    const watchBeforeWriteup = await page.evaluate(() => {
      const watchEl = document.querySelector('.movie-page-watch');
      const writeupEl = document.querySelector('.movie-editorial, .movie-overview');
      if (!watchEl || !writeupEl) return false;
      return !!(watchEl.compareDocumentPosition(writeupEl) & Node.DOCUMENT_POSITION_FOLLOWING);
    });
    expect(watchBeforeWriteup).toBe(true);
    const titleBeforeLog = await page.evaluate(() => {
      const title = document.querySelector('h1.movie-page-title');
      const log = document.querySelector('.abh-guest-log');
      if (!title || !log) return false;
      return !!(title.compareDocumentPosition(log) & Node.DOCUMENT_POSITION_FOLLOWING);
    });
    expect(titleBeforeLog).toBe(true);
    await expect(page.locator('.abh-fbia-banner')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'I watched this' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Save with notes' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Sign In to Add a Release' })).toHaveCount(0);
    await expect(page.locator('details.abh-disc-add')).toHaveCount(0);
    await expect(page.getByRole('radiogroup', { name: 'Rate this movie' })).toBeVisible();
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
  await expect(page.locator('.abh-register .abh-login-copy')).toContainText('join the discussion');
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
  const afterHoneypot = await mailhogBodies();
  expect(afterHoneypot.some((body) => body.includes(`Honeypot ${token}`))).toBe(false);

  clearContactRateLimit();
  await page.goto('/contact/');
  await page.locator('#abh_name').fill('Playwright');
  await page.locator('#abh_email').fill('playwright@example.com');
  await page.locator('#abh_subject').fill('Local test');
  await page.locator('#abh_message').fill(`Hello from ${token}`);
  await page.getByRole('button', { name: 'Send message' }).click();
  await expect(page.locator('.abh-contact-success')).toContainText('your message is on its way');

  let found = false;
  for (let attempt = 0; attempt < 10; attempt += 1) {
    const bodies = await mailhogBodies();
    if (bodies.some((body) => body.includes(`Hello from ${token}`))) {
      found = true;
      break;
    }
    await page.waitForTimeout(300);
  }
  expect(found).toBe(true);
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
