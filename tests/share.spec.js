const { test, expect } = require('@playwright/test');
const { newAbhContext, openFirstWriteup, tap } = require('./support/nav');

function livePermalink(page) {
  return `https://anywherebuthollywood.com${new URL(page.url()).pathname}`;
}

async function openShareTargets(page) {
  const share = page.locator('.abh-movie-share');
  await expect(share).toBeVisible();
  const list = share.locator('.abh-movie-share-list');
  if (!(await list.isVisible())) {
    // Chromium's navigator.share hijacks the summary click, so open the
    // details element directly when the test needs the target list.
    await share.evaluate((el) => {
      el.open = true;
    });
  }
  await expect(list).toBeVisible();
  return share;
}

test.describe('movie share buttons', { tag: '@anonymous' }, () => {
  test('share links carry the live permalink and the film title', async ({ page }) => {
    await openFirstWriteup(page);
    const share = await openShareTargets(page);

    const permalink = livePermalink(page);
    const title = ((await page.locator('h1.movie-page-title').textContent()) || '').trim();

    const facebook = decodeURIComponent(await share.locator('.abh-movie-share-facebook').getAttribute('href'));
    expect(facebook).toContain('facebook.com/sharer');
    expect(facebook).toContain(permalink);

    const threads = decodeURIComponent(await share.locator('.abh-movie-share-threads').getAttribute('href'));
    expect(threads).toContain(permalink);
    expect(threads).toContain(title);

    const reddit = decodeURIComponent(await share.locator('.abh-movie-share-reddit').getAttribute('href'));
    expect(reddit).toContain(permalink);

    const email = decodeURIComponent(await share.locator('.abh-movie-share-email').getAttribute('href'));
    expect(email).toMatch(/^mailto:/);
    expect(email).toContain(permalink);

    for (const id of ['facebook', 'instagram', 'threads', 'reddit', 'email', 'copy', 'more']) {
      await expect(share.locator(`.abh-movie-share-${id}`)).toHaveAttribute('data-tip', /\S/);
    }

    await expect(share.locator('.abh-movie-share-copy')).toHaveAttribute('data-abh-copy', permalink);
  });

  // The Share control stays one pill until opened. Opened, the targets shrink
  // instead of wrapping the last one onto a second line.
  test('the share row stays on one line on a phone', async ({ page }) => {
    await openFirstWriteup(page);
    await expect(page.locator('.abh-movie-share-toggle')).toBeVisible();
    const share = await openShareTargets(page);
    const list = share.locator('.abh-movie-share-list');

    for (const width of [430, 409, 390, 360]) {
      await page.setViewportSize({ width, height: 800 });
      const row = await list.evaluate((ul) => {
        const items = Array.from(ul.querySelectorAll('.abh-movie-share-btn')).filter((btn) => {
          const box = btn.getBoundingClientRect();
          return box.width > 0 && box.height > 0;
        });
        return {
          count: items.length,
          rows: new Set(items.map((btn) => Math.round(btn.getBoundingClientRect().top))).size,
          widths: items.map((btn) => Math.round(btn.getBoundingClientRect().width)),
        };
      });
      expect(row.count, `${width}px hides the buttons`).toBeGreaterThan(4);
      expect(row.rows, `${width}px wraps the share row`).toBe(1);
      for (const buttonWidth of row.widths) {
        expect(buttonWidth, `${width}px squashes a button`).toBeGreaterThanOrEqual(30);
      }
    }
  });

  test('the copy button reports the link and fills the clipboard', async ({ browser }, testInfo) => {
    const context = await newAbhContext(browser, testInfo);
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    const page = await context.newPage();
    try {
      await openFirstWriteup(page);
      const permalink = livePermalink(page);
      const share = await openShareTargets(page);

      const copy = share.locator('.abh-movie-share-copy');
      await expect(copy).toBeVisible();
      // Coordinate clicks land on the sticky search bar. Fire the control itself.
      await copy.evaluate((el) => el.click());

      await expect(share.locator('.abh-movie-share-note')).toHaveText('Link copied.');
      if (testInfo.project.name === 'mobile') {
        return;
      }
      await expect
        .poll(async () => page.evaluate(() => navigator.clipboard.readText()))
        .toBe(permalink);
    } finally {
      await context.close();
    }
  });

  test('the native share sheet is offered and posts the live permalink', async ({ browser }, testInfo) => {
    const context = await newAbhContext(browser, testInfo);
    await context.addInitScript(() => {
      window.__abhShareCalls = [];
      Object.defineProperty(navigator, 'share', {
        configurable: true,
        value: (data) => {
          window.__abhShareCalls.push(data);
          return Promise.resolve();
        },
      });
    });
    const page = await context.newPage();
    try {
      await openFirstWriteup(page);
      const permalink = livePermalink(page);
      const share = page.locator('.abh-movie-share');
      await expect(share).toHaveAttribute('data-abh-share-url', permalink);

      await share.locator('.abh-movie-share-toggle').evaluate((el) => el.click());
      const calls = await page.evaluate(() => window.__abhShareCalls);
      expect(calls).toHaveLength(1);
      expect(calls[0].url).toBe(permalink);
      expect(String(calls[0].title)).not.toBe('');
    } finally {
      await context.close();
    }
  });
});
