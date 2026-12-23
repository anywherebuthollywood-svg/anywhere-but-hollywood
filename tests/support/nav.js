const { expect } = require('@playwright/test');
const { applyAbhTheme, abhThemeStorageState } = require('./theme');

const PASSWORD = 'Local-playwright-1';
const LOGIN_PATH = /\/login\/?/;

async function loginErrorText(page) {
  const error = page.locator('#login_error');
  if (!(await error.count())) {
    return '';
  }
  return (await error.innerText()).replace(/\s+/g, ' ').trim();
}

/**
 * Sign in through the real /login/ form.
 *
 * WordPress answers a refused login with another /login/ render, so "the URL is
 * still /login/" cannot tell a bad password from a click that never reached the
 * submit control: the theme re-parents the Google button next to #wp-submit on
 * load, and a mobile tap occasionally lands on that instead. Wait for the
 * navigation and for #login_error in parallel, report the real reason when the
 * login was refused, and only re-submit when the form was never sent at all.
 */
async function signIn(page, login, password = PASSWORD, options = {}) {
  const { clearCookies = false, redirectTo = '' } = options;
  const target = redirectTo
    ? `/login/?redirect_to=${encodeURIComponent(redirectTo)}`
    : '/login/';
  let cookieError = '';
  if (clearCookies) {
    await page.context().clearCookies();
  }
  for (let attempt = 1; attempt <= 3; attempt += 1) {
    // Reloading /login/ also refreshes the form's nonce and test cookie, so a
    // retry starts from a clean page rather than a half-submitted one.
    await page.goto(target);
    await expect(page.locator('#loginform')).toBeVisible();
    await page.locator('#user_login').fill(login, { force: true });
    await page.locator('#user_pass').fill(password, { force: true });

    if (attempt === 3) {
      // Both real clicks missed the form: submit it directly.
      await page.locator('#loginform').evaluate((form) => form.requestSubmit());
    } else {
      await page.getByRole('button', { name: 'Sign in' }).click();
    }

    const outcome = await Promise.race([
      page
        .waitForURL((url) => !LOGIN_PATH.test(url.pathname), { timeout: 10_000 })
        .then(() => 'navigated', () => 'stalled'),
      page
        .locator('#login_error')
        .waitFor({ state: 'visible', timeout: 10_000 })
        .then(() => 'rejected', () => 'stalled'),
    ]);

    if (outcome === 'navigated') {
      return;
    }
    if (outcome === 'rejected') {
      const text = await loginErrorText(page);
      // A blocked or missing test cookie is a first-load artifact that the next
      // attempt fixes by loading /login/ again; a password is not.
      if (!/cookie/i.test(text)) {
        throw new Error(`Sign in as ${login} was refused: ${text}`);
      }
      cookieError = text;
    }
  }
  throw new Error(
    `Sign in as ${login} never left ${page.url()}${cookieError ? `: ${cookieError}` : ''}`
  );
}

/**
 * Clears WordPress' "confirm your admin email" interstitial after an admin login.
 */
async function dismissAdminEmailConfirm(page) {
  if (!page.url().includes('confirm_admin_email')) {
    return;
  }
  await page.getByRole('link', { name: 'Remind me later' }).click();
  await page.waitForURL((url) => !url.toString().includes('/login'));
}

async function revealLibrarySort(page) {
  const details = page.locator('.library-sort details.library-sort-menu');
  const opt = page.locator('.library-sort a.library-sort-opt').first();
  if ((await details.count()) && !(await opt.isVisible())) {
    await details.evaluate((el) => {
      el.open = true;
    });
    await expect(opt).toBeVisible();
  }
}

async function clickLibrarySort(page, locator) {
  if (!(await locator.isVisible())) {
    await revealLibrarySort(page);
  }
  await locator.click();
}

async function revealLibraryAvail(page) {
  const details = page.locator('.library-avail-switch details.library-avail-menu');
  const opt = page.locator('.library-avail-switch a.library-avail-main').first();
  if ((await details.count()) && !(await opt.isVisible())) {
    await details.evaluate((el) => {
      el.open = true;
    });
    await expect(opt).toBeVisible();
  }
}

async function tap(locator) {
  await locator.evaluate((el) => el.scrollIntoView({ block: 'center', inline: 'center' }));
  const box = await locator.boundingBox();
  if (!box) {
    throw new Error('element is not visible');
  }
  await locator.page().mouse.click(box.x + box.width / 2, box.y + box.height / 2);
}

function mobileNav(page) {
  const width = page.viewportSize()?.width ?? 1280;
  return width <= 1023;
}

function phoneHeader(page) {
  return (page.viewportSize()?.width ?? 1280) <= 640;
}

async function openHeaderSearch(page) {
  const inlineForm = page.locator('.header-library-invite-search form.abh-movie-search');
  if (await inlineForm.locator('input[type="search"]').isVisible().catch(() => false)) {
    return inlineForm;
  }
  const overlayForm = page.locator('.abh-header-search-slot form.abh-movie-search');
  if (await overlayForm.locator('input[type="search"]').isVisible().catch(() => false)) {
    return overlayForm;
  }
  const toggle = page.locator('.abh-header-search-toggle');
  if (await toggle.isVisible()) {
    await toggle.click();
  } else {
    const tab = page.locator('a.abh-loop-nav-search').first();
    if (await tab.isVisible()) {
      await tab.click();
    } else {
      await toggle.evaluate((el) => el.click());
    }
  }
  await expect(page.locator('body')).toHaveClass(/is-abh-header-search/);
  const search = page.locator('.abh-header-search-slot form.abh-movie-search');
  await expect(search.locator('input[type="search"]')).toBeVisible();
  return search;
}

async function drawerIsOpen(page) {
  const drawer = page.locator('#iot-menu-left');
  if (!(await drawer.count())) {
    return false;
  }
  const left = await drawer.evaluate((el) => getComputedStyle(el).left);
  return left === '0px';
}

async function closeDrawer(page) {
  const drawer = page.locator('#iot-menu-left');
  if (!(await drawer.count()) || !(await drawerIsOpen(page))) {
    return;
  }
  await page.locator('.iot-menu-left-filter').click({ force: true });
  await expect(drawer).not.toHaveCSS('left', '0px', { timeout: 4000 });
}

/**
 * The off-canvas drawer (a #primary-menu clone) and the desktop primary menu
 * both drop the Library row. The header invite box is the single affordance
 * on every layout: its Library link for a member, its sign-in action for a
 * guest.
 *
 * @param {import('@playwright/test').Page} page
 * @param {'library'|'login'} href Where the header affordance points. A
 *   signed-out visitor gets the login screen (which carries the register link);
 *   a member goes straight in. After sign-in they land on the front page.
 */
async function expectLibraryNav(page, href = 'library') {
  await expect(page.locator('#iot-menu-left a[data-abh-library="1"]')).toHaveCount(0);
  await expect(page.locator('#primary-menu a[data-abh-library="1"]')).toHaveCount(0);

  if (href === 'login') {
    // A guest's way in is the invite's compact sign-in control.
    await expect(page.locator('.header-library-invite-signin')).toHaveAttribute(
      'href',
      /\/login\/?(\?|$)/
    );
    return;
  }
  await expect(page.locator('.header-library-invite-watchlist')).toHaveCount(0);
}

async function expectHeaderShelfLinks(page, { picks = true } = {}) {
  const headerNav = page.locator('.abh-top-bar').getByRole('navigation', { name: 'Picks and shelves' });
  const loopNav = page.getByRole('navigation', { name: 'Picks and shelves' });
  const discover = page.getByRole('navigation', { name: 'Discover' });
  const inHeader = (await headerNav.count()) > 0;
  const hasLoop = (await loopNav.count()) > 0;
  if (inHeader || hasLoop) {
    const nav = inHeader ? headerNav : loopNav.first();
    await expect(nav).toBeVisible();
    await expect(nav.locator('.abh-loop-nav-featured')).toBeVisible();
    await expect(nav.getByRole('link', { name: /^Journal$/ })).toHaveCount(0);
    if (picks) {
      await expect(nav.locator('.abh-loop-nav-picks')).toBeVisible();
    }
  } else {
    await expect(discover.first()).toBeVisible();
    await expect(discover.getByRole('link', { name: /Featured/ })).toBeVisible();
    if (picks) {
      await expect(discover.getByRole('link', { name: /^Picks/ })).toBeVisible();
    }
  }
  const stuff = await openMyStuffMenu(page);
  const phoneShelves = phoneHeader(page);
  const shelfNames = [/^Someday/, /^Saw it/, /^Calendar/, /^Pinboard/];
  for (const name of shelfNames) {
    const link = stuff.getByRole('link', { name });
    if (phoneShelves) {
      await expect(link).toBeVisible();
      await expect(link).toHaveText(/\(\d+\)/);
    } else {
      await expect(link).toHaveCount(0);
    }
  }
  await expect(stuff.getByRole('link', { name: /^Streaming/ })).toBeVisible();
  await expect(stuff.getByRole('link', { name: /^Streaming/ })).toHaveText(/\(\d+\)/);
  await closeMyStuff(page);
}

async function openDrawer(page) {
  const drawer = page.locator('#iot-menu-left');
  const hamburger = page.locator('.iot-menu-left-open');
  for (let attempt = 0; attempt < 5; attempt += 1) {
    await page.waitForLoadState('domcontentloaded');
    await hamburger.waitFor({ state: 'visible' });
    await drawer.waitFor({ state: 'attached' });
    if (await drawerIsOpen(page)) {
      return;
    }
    await hamburger.click();
    try {
      await expect(drawer).toHaveCSS('left', '0px', { timeout: 4000 });
      return;
    } catch (err) {
      if (attempt === 4) {
        throw err;
      }
    }
  }
}

async function clickFeaturedPoster(cell) {
  await cell.evaluate((el) => el.scrollIntoView({ block: 'center', inline: 'nearest' }));
  const inner = cell.locator('a.abh-home-recent-poster-link');
  const hasInner = (await inner.count()) > 0;
  const click = () => (hasInner ? inner.evaluate((el) => el.click()) : cell.click());
  const page = cell.page();
  const before = page.url();
  await click();
  // Home recent cells open the film on the first tap. Other hover posters
  // still spend a coarse first tap revealing trailer / actions.
  const left = await page.waitForURL((url) => url.href !== before, { timeout: 1500 }).then(() => true).catch(() => false);
  if (left) {
    return;
  }
  const peeked = await cell.evaluate((el) => el.classList.contains('is-poster-peek')).catch(() => false);
  if (peeked) {
    await click();
  }
}

async function openFirstWriteup(page) {
  await page.goto('/');
  await clickFeaturedPoster(page.locator('.abh-front-featured .abh-home-recent-cell').first());
  await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
  // The movie page prints its library and share handlers in inline scripts at the
  // end of the body, so a click fired the moment the URL changes can be lost.
  // Wait for the document to finish parsing before a caller clicks anything.
  await page.waitForLoadState('domcontentloaded');
}

async function openMyLibrary(page) {
  // Anything left on top of the page would swallow these taps: a drawer opened
  // by a previous step keeps its .iot-menu-left-filter overlay over the invite,
  // and Playwright then retries the click until the test times out.
  await closeDrawer(page);
  const invite = page.locator('.header-library-invite');
  if (await invite.count()) {
    if (await invite.evaluate((el) => el.classList.contains('is-logged-in'))) {
      await page.goto('/library/');
      return;
    }
    // Guest Sign in sits in the header auth cluster, outside the invite box.
    const signIn = page.locator('.abh-header-auth .header-library-invite-signin, .header-library-invite .header-library-invite-signin').first();
    await signIn.click();
    return;
  }
  await page.goto('/library/');
}

function headerAccountMenu(page) {
  return page.locator('.header-account-menu').first();
}

async function visibleMyStuff(page) {
  const compact = page.locator('details.abh-my-stuff').first();
  if ((await compact.count()) && (await compact.locator('summary').isVisible())) {
    return compact;
  }
  return page.locator('details.nav-mystuff').first();
}

async function openMyStuffMenu(page) {
  const stuff = await visibleMyStuff(page);
  await expect(stuff.locator('summary')).toBeVisible();
  if (!(await stuff.evaluate((el) => el.open))) {
    await stuff.locator('summary').click();
  }
  return stuff;
}

async function closeMyStuff(page) {
  const open = page.locator('details.abh-my-stuff[open], details.nav-mystuff[open]').first();
  if (await open.count()) {
    await open.locator('summary').click();
  }
}

async function openMyStuff(page, name) {
  const stuff = await openMyStuffMenu(page);
  if (name) {
    const re = name instanceof RegExp ? name : new RegExp(`^${name}`);
    await stuff.getByRole('link', { name: re }).click();
  }
  return stuff;
}

async function clickShelfNav(page, key) {
  const names = {
    someday: 'Someday',
    watched: 'Saw it',
    calendar: 'Calendar',
    pinboard: 'Pinboard',
    journal: 'Journal',
    services: 'Streaming',
  };
  const loop = page.getByRole('navigation', { name: 'Picks and shelves' }).locator(`.abh-loop-nav-${key}`).first();
  if ((await loop.count()) && (await loop.isVisible())) {
    await loop.click();
    return;
  }
  const icons = {
    calendar: '.header-library-invite-cal',
    pinboard: '.header-library-invite-pin',
    watched: '.header-library-invite-sawit',
    someday: '.header-library-invite-stack a.abh-conjure-stack-progress',
  };
  if (icons[key]) {
    const icon = page.locator(icons[key]).first();
    if (await icon.isVisible()) {
      await icon.click();
      return;
    }
  }
  await openMyStuff(page, names[key] || key);
}

async function openAdminMenu(page) {
  const hamburger = page.locator('.iot-menu-left-open');
  if (await hamburger.isVisible()) {
    await openDrawer(page);
    await page.waitForFunction(() => {
      const menu = document.querySelector('#iot-menu-left > ul.iot-menu-left-ul');
      return Boolean(menu && window.jQuery && window.jQuery(menu).data('abh-accordion'));
    });
    const toggle = page.locator('#iot-menu-left a[data-abh-admin="1"]');
    await expect(toggle).toBeVisible();
    await toggle.click();
    const menu = toggle.locator('xpath=..').locator('ul');
    await expect(menu.getByRole('link', { name: 'ABH Movies', exact: true })).toBeVisible();
    return menu;
  }
  const stuff = page.locator('details.abh-my-stuff').first();
  await stuff.locator('summary').click();
  const menu = stuff.locator('.abh-my-stuff-menu');
  await expect(menu.getByRole('link', { name: 'ABH Movies', exact: true })).toBeVisible();
  return menu;
}

async function signOut(page) {
  const hamburger = page.locator('.iot-menu-left-open');
  if (await hamburger.isVisible()) {
    await openDrawer(page);
    const admin = page.locator('#iot-menu-left a[data-abh-admin="1"]');
    if (await admin.count()) {
      await admin.click();
    }
    await page.locator('#iot-menu-left a[data-abh-signout="1"]').click();
    return;
  }
  const stuff = await visibleMyStuff(page);
  if ((await stuff.count()) && (await stuff.locator('summary').isVisible())) {
    if (!(await stuff.evaluate((el) => el.open))) {
      await stuff.locator('summary').click();
    }
    await stuff.getByRole('link', { name: 'Sign out', exact: true }).click();
    return;
  }
  const wrap = headerAccountMenu(page);
  if (await wrap.locator('summary').isVisible()) {
    await wrap.locator('summary').click();
    await wrap.getByRole('link', { name: 'Sign out', exact: true }).click();
    return;
  }
  const href = await page.evaluate(() => {
    if (window.abhSignOutNav && window.abhSignOutNav.url) {
      return window.abhSignOutNav.url;
    }
    const a = document.querySelector('a[data-abh-signout="1"], .header-account-signout a');
    return a ? a.getAttribute('href') : '';
  });
  expect(href).toBeTruthy();
  await page.goto(href);
}

async function expectSignedIn(page) {
  await expect(page.locator('.header-library-invite')).toHaveClass(/is-logged-in/);
}

async function expectSignedOut(page) {
  // Guests have no hamburger or drawer, including on a phone. Sign out is
  // gone, and the header offers Sign in again.
  if (await mobileNav(page)) {
    await expect(page.locator('.iot-menu-left-open')).toHaveCount(0);
    await expect(page.locator('#iot-menu-left a[data-abh-signout="1"]')).toHaveCount(0);
  }
  await expect(page.locator('.abh-header-auth .header-library-invite-signin')).toBeVisible();
}

async function expectNoStaffEditLinks(scope) {
  await expect(scope.getByRole('link', { name: 'Edit writeup', exact: true })).toHaveCount(0);
  await expect(scope.getByRole('link', { name: 'Edit movie', exact: true })).toHaveCount(0);
  await expect(scope.getByRole('link', { name: 'Edit page', exact: true })).toHaveCount(0);
  await expect(scope.getByRole('link', { name: 'Edit post', exact: true })).toHaveCount(0);
}

function contextOptions(testInfo) {
  const use = testInfo.project.use;
  const options = {
    ignoreHTTPSErrors: true,
    extraHTTPHeaders: {
      ...(use.extraHTTPHeaders || {}),
      'X-ABH-Playwright': '1',
    },
    viewport: use.viewport,
    userAgent: use.userAgent,
    isMobile: use.isMobile,
    hasTouch: use.hasTouch,
    deviceScaleFactor: use.deviceScaleFactor,
    colorScheme: use.colorScheme,
  };
  const themeState = abhThemeStorageState();
  if (themeState && !use.storageState) {
    options.storageState = themeState;
  } else if (use.storageState) {
    options.storageState = use.storageState;
  }
  return options;
}

async function newAbhContext(browser, testInfo, extra = {}) {
  const context = await browser.newContext({ ...contextOptions(testInfo), ...extra });
  await applyAbhTheme(context);
  return context;
}

module.exports = {
  PASSWORD,
  signIn,
  dismissAdminEmailConfirm,
  tap,
  revealLibrarySort,
  clickLibrarySort,
  revealLibraryAvail,
  mobileNav,
  phoneHeader,
  openHeaderSearch,
  openDrawer,
  closeDrawer,
  expectLibraryNav,
  expectHeaderShelfLinks,
  clickFeaturedPoster,
  openFirstWriteup,
  openMyLibrary,
  headerAccountMenu,
  openMyStuff,
  openMyStuffMenu,
  closeMyStuff,
  clickShelfNav,
  openAdminMenu,
  signOut,
  expectSignedIn,
  expectSignedOut,
  expectNoStaffEditLinks,
  newAbhContext,
  contextOptions,
};
