const { expect } = require('@playwright/test');
const { applyAbhTheme, abhThemeStorageState } = require('./theme');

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

async function expectLibraryNav(page, visible) {
  if (mobileNav(page)) {
    await openDrawer(page);
    const lib = page.locator('#iot-menu-left a[data-abh-library="1"]');
    if (visible) {
      await expect(lib).toBeVisible();
    } else {
      await expect(lib).toHaveCount(0);
    }
    await closeDrawer(page);
    return;
  }
  const lib = page.locator('#primary-menu a[data-abh-library="1"]');
  if (visible) {
    await expect(lib).toBeVisible();
  } else {
    await expect(lib).toHaveCount(0);
  }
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

async function openFirstWriteup(page) {
  await page.goto('/');
  await page.locator('#primary article.type-movie h2.entry-title').first().click();
  await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
}

async function openMyLibrary(page) {
  const invite = page.locator('.header-library-invite');
  if (await invite.count()) {
    if (await invite.evaluate((el) => el.classList.contains('is-logged-in'))) {
      await invite.locator('.header-library-invite-copy').click();
      return;
    }
    const mobileAction = invite.locator('.header-library-invite-action-mobile');
    if (await mobileAction.isVisible()) {
      await mobileAction.click();
      return;
    }
    await invite.locator('.abh-header-signin').click();
    return;
  }
  if (await mobileNav(page)) {
    await openDrawer(page);
    await page.locator('#iot-menu-left a[data-abh-library="1"]').click();
    return;
  }
  await page.locator('.menu-item-abh-library-top a').first().click();
}

async function openAdminMenu(page) {
  if (await mobileNav(page)) {
    await openDrawer(page);
    await page.waitForFunction(() => {
      const menu = document.querySelector('#iot-menu-left > ul.iot-menu-left-ul');
      return Boolean(menu && window.jQuery && window.jQuery(menu).data('abh-accordion'));
    });
    const toggle = page.locator('#iot-menu-left a[data-abh-admin="1"]');
    await expect(toggle).toBeVisible();
    await toggle.click();
    const menu = toggle.locator('xpath=..').locator('ul');
    await expect(menu.getByRole('link', { name: 'Shots', exact: true })).toBeVisible();
    return menu;
  }
  await page.getByRole('button', { name: 'Admin' }).click();
  const menu = page.locator('.abh-header-admin-menu');
  await expect(menu).toBeVisible();
  return menu;
}

async function signOut(page) {
  if (await mobileNav(page)) {
    await openDrawer(page);
    const admin = page.locator('#iot-menu-left a[data-abh-admin="1"]');
    if (await admin.count()) {
      await admin.click();
    }
    await page.locator('#iot-menu-left a[data-abh-signout="1"]').click();
    return;
  }
  await page.locator('.abh-header-account a', { hasText: 'Sign Out' }).click();
}

async function expectSignedIn(page) {
  if (await mobileNav(page)) {
    await openDrawer(page);
    await expect(page.locator('#iot-menu-left a[data-abh-signout="1"]')).toBeVisible();
    return;
  }
  await expect(page.locator('.abh-header-account')).toContainText('Sign Out');
}

async function expectSignedOut(page) {
  if (await mobileNav(page)) {
    await openDrawer(page);
    await expect(page.locator('#iot-menu-left a[data-abh-signout="1"]')).toHaveCount(0);
    return;
  }
  await expect(page.locator('.abh-header-account')).toContainText('Sign In');
}

async function expectNoStaffEditLinks(scope) {
  await expect(scope.getByRole('link', { name: 'Edit writeup', exact: true })).toHaveCount(0);
  await expect(scope.getByRole('link', { name: 'Edit Movie', exact: true })).toHaveCount(0);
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
  tap,
  mobileNav,
  openDrawer,
  closeDrawer,
  expectLibraryNav,
  openFirstWriteup,
  openMyLibrary,
  openAdminMenu,
  signOut,
  expectSignedIn,
  expectSignedOut,
  expectNoStaffEditLinks,
  newAbhContext,
  contextOptions,
};
