const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

const SUPPORT = '/www/kinsta/public/anywherebuthollywood/tests/support/offers.php';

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
      SUPPORT,
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

// The watch card's country picker used to be a native <select>. Its option rows
// are painted by the OS, so `option:hover` never turned one gold the way every
// other dropdown on the site does. It is a <details> list now, and this spec
// holds the gold to the site's own stylesheets rather than to a copy of them.
const GOLD = 'rgb(244, 193, 90)';
const WHITE = 'rgb(255, 255, 255)';
const NAVY = 'rgb(42, 70, 87)';
const DARK_TEXT = 'rgb(238, 244, 248)';

test.describe('watch country menu', () => {
  test.setTimeout(60_000);
  let fixture = {};

  test.beforeAll(() => {
    fixture = wp('page_fixture');
    if (fixture.error) {
      throw new Error(fixture.error);
    }
  });

  test.afterAll(() => {
    wp('page_cleanup');
    wp('cleanup');
  });

  test('choosing a country swaps the panel and folds the menu away', async ({ page }) => {
    expect(fixture.codes.length).toBeGreaterThan(1);
    const [first, second] = fixture.codes;
    const [firstName, secondName] = fixture.names;

    await page.goto(fixture.url);
    const menu = page.locator('.abh-watch-country-menu');
    await expect(menu).toHaveCount(1);
    const summary = menu.locator('summary');
    const firstPanel = page.locator(`.abh-watch-country[data-country="${first}"]`);
    const secondPanel = page.locator(`.abh-watch-country[data-country="${second}"]`);

    // Nothing at home, so the menu opens naming the first country with offers,
    // and that country's panel is the one on show.
    await expect(summary).toHaveText(firstName);
    await expect(firstPanel).toBeVisible();
    await expect(secondPanel).toBeHidden();

    await summary.click();
    await expect(menu).toHaveJSProperty('open', true);
    await menu.locator(`.abh-watch-country-choice[data-country="${second}"]`).click();
    await expect(menu).toHaveJSProperty('open', false);
    await expect(summary).toHaveText(secondName);
    await expect(secondPanel).toBeVisible();
    await expect(firstPanel).toBeHidden();
    await expect(menu.locator('.abh-watch-country-option.is-current .abh-watch-country-choice')).toHaveAttribute(
      'data-country',
      second
    );
    await expect(summary).toBeFocused();

    // The open menu folds away on an outside click, like the header menus.
    // Scoped to the watch card's own title: the geo-blocked rail is rendered
    // inside this section and borrows the same title class, so a bare click is
    // two elements.
    await summary.click();
    await expect(menu).toHaveJSProperty('open', true);
    await page.locator('.abh-justwatch > .abh-justwatch-title').click();
    await expect(menu).toHaveJSProperty('open', false);
  });

  test('the country rows go gold on hover and focus, like the other dropdowns', async ({ page }) => {
    const seeded = wp('markup_html');
    expect(seeded.error).toBeUndefined();
    expect(seeded.html).toContain('abh-watch-country-menu');

    await page.goto('/');
    // The section is dropped on top of the page so the sticky header and the
    // footer bar cannot intercept the pointer, but the stylesheets in play are
    // the site's own.
    await page.evaluate((markup) => {
      const host = document.createElement('div');
      host.id = 'abh-watch-country-test';
      host.style.cssText =
        'position:fixed;left:0;top:0;z-index:2147483647;width:420px;padding:16px;background:#162129;';
      host.innerHTML = markup;
      document.body.appendChild(host);
    }, seeded.html);

    const menu = page.locator('#abh-watch-country-test .abh-watch-country-menu');
    const summary = menu.locator('summary');
    const rows = menu.locator('.abh-watch-country-choice');
    expect(await rows.count()).toBe(2);

    // Shut, the trigger carries the theme's text colour, and it warms to gold
    // under the pointer just like the library sort and the header menus.
    await expect(summary).toHaveCSS('color', DARK_TEXT);
    await summary.hover();
    await expect(summary).toHaveCSS('color', GOLD);
    await page.mouse.move(600, 500);
    await expect(summary).toHaveCSS('color', DARK_TEXT);

    await summary.click();
    await expect(menu).toHaveJSProperty('open', true);
    await expect(summary).toHaveCSS('color', GOLD);

    // The chosen country stays gold; every other row is white on nothing until
    // hover or focus, then gold on navy like the other dropdowns.
    const current = menu.locator('.abh-watch-country-option.is-current .abh-watch-country-choice');
    const other = menu.locator('.abh-watch-country-option:not(.is-current) .abh-watch-country-choice').first();
    await expect(current).toHaveCSS('color', GOLD);
    await expect(other).toHaveCSS('color', WHITE);
    await expect(other).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await other.hover();
    await expect(other).toHaveCSS('color', GOLD);
    await expect(other).toHaveCSS('background-color', NAVY);
    await expect(current).toHaveCSS('color', GOLD);

    // Keyboard users get the same highlight from focus alone.
    await page.mouse.move(600, 500);
    await other.focus();
    await expect(other).toHaveCSS('color', GOLD);
    await expect(other).toHaveCSS('background-color', NAVY);
    await expect(current).toHaveCSS('color', GOLD);
  });
});
