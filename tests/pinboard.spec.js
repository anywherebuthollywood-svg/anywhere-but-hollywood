const { test, expect } = require('@playwright/test');
const { mobileNav, newAbhContext, signIn, tap } = require('./support/nav');
const { execFileSync } = require('node:child_process');

const MEMBER = 'abhplay1';
const OTHER = 'abhplay2';
let socialWas = '0';

function wp(action, env = {}) {
  const output = execFileSync(
    'docker',
    [
      'exec',
      '-e',
      `ABH_TEST_ACTION=${action}`,
      ...Object.entries(env).flatMap(([key, value]) => ['-e', `${key}=${value}`]),
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval-file',
      '/www/kinsta/public/anywherebuthollywood/tests/support/members.php',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

function seed(env) {
  const result = wp('collage-seed', env);
  if (result.error) {
    throw new Error(result.error);
  }
  return result;
}

async function savePinboard(page) {
  const save = page.locator('.abh-pinboard-toolbar .abh-profile-collage-save');
  await expect(save).toBeVisible();
  await save.evaluate((el) => el.click());
  await expect(page).not.toHaveURL(/edit=1/, { timeout: 15_000 });
}

test.describe('pinboard', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(60_000);

  test.beforeAll(() => {
    const result = wp('ensure');
    if (result.error) {
      throw new Error(result.error);
    }
    socialWas = result.social || '0';
  });

  test.afterAll(() => {
    wp('cleanup', { ABH_SOCIAL_WAS: socialWas });
  });

  test.beforeEach(() => {
    wp('reset');
  });

  test('a shelf poster opens a lightbox that walks the shelf and closes on Escape', async ({ page }) => {
    const seeded = seed({ ABH_PINS: 2, ABH_PLACED: 0, ABH_LIBRARY: 2 });
    expect(seeded.shelf).toBe(2);

    await signIn(page, MEMBER);
    await page.goto('/library/?tab=pinboard&edit=1');
    await expect(page.locator('.abh-pinboard-toolbar .abh-profile-collage-save')).toBeVisible();

    const items = page.locator('.abh-profile-shelf-item');
    await expect(items).toHaveCount(2);
    await expect(page.locator('.abh-profile-shelf-count')).toHaveText('2 of 99');

    const light = page.locator('#abh-shelf-lightbox');
    await expect(light).toBeHidden();

    await tap(items.first().locator('.abh-profile-shelf-face'));
    await expect(light).toBeVisible();

    // The lightbox swaps the grid size segment for the original: a thumbnail's
    // crop is not the picture the reader asked to see.
    const image = light.locator('.abh-lightbox-img');
    await expect(image).toHaveAttribute('src', /\/original\//);
    const first = await image.getAttribute('src');
    await expect(image).toHaveAttribute('alt', seeded.titles[0]);

    // Two posters on the shelf means both arrows are live.
    const prev = light.getByRole('button', { name: 'Previous' });
    const next = light.getByRole('button', { name: 'Next' });
    await expect(prev).toBeVisible();
    await expect(next).toBeVisible();

    await tap(next);
    await expect.poll(async () => image.getAttribute('src')).not.toBe(first);
    await expect(image).toHaveAttribute('alt', seeded.titles[1]);

    // The shelf is a ring: stepping past the last poster comes back to the first.
    await tap(next);
    await expect(image).toHaveAttribute('src', first);
    await tap(prev);
    await expect(image).toHaveAttribute('alt', seeded.titles[1]);

    await page.keyboard.press('Escape');
    await expect(light).toBeHidden();
    await expect(page.locator('body')).not.toHaveCSS('overflow', 'hidden');
  });

  test('a poster dropped on the board lands where the pointer let go and stays there', async ({ page }) => {
    seed({ ABH_PINS: 1, ABH_PLACED: 0, ABH_LIBRARY: 1 });

    await signIn(page, MEMBER);
    await page.goto('/library/?tab=pinboard&edit=1');

    const shelfItem = page.locator('.abh-profile-shelf-item').first();
    await expect(shelfItem).toBeVisible();
    const board = page.locator('.abh-profile-collage');
    await board.scrollIntoViewIfNeeded();

    const itemBox = await shelfItem.boundingBox();
    const boardBox = await board.boundingBox();
    expect(itemBox).toBeTruthy();
    expect(boardBox).toBeTruthy();

    // The first move is straight down: the shelf reads a sideways drag as a
    // scroll of its own strip, so a diagonal drag can be taken for one.
    const dropX = boardBox.x + boardBox.width * 0.4;
    const dropY = boardBox.y + boardBox.height * 0.35;
    const wantedX = ((dropX - boardBox.x) / boardBox.width) * 100;
    const wantedY = ((dropY - boardBox.y) / boardBox.height) * 100;
    await page.mouse.move(itemBox.x + itemBox.width / 2, itemBox.y + itemBox.height / 2);
    await page.mouse.down();
    await page.mouse.move(itemBox.x + itemBox.width / 2, itemBox.y + itemBox.height / 2 + 40, { steps: 4 });
    await page.mouse.move(dropX, dropY, { steps: 8 });
    await page.mouse.up();

    const pin = page.locator('.abh-profile-pin').first();
    await expect(pin).toBeVisible({ timeout: 15_000 });
    await expect(page.locator('.abh-profile-shelf-item')).toHaveCount(0);
    await expect(page.locator('.abh-profile-shelf-count')).toHaveText('1 of 99');

    // The poster is centred on the point the pointer let go. Read the pin and
    // the board in one pass: dropping a poster out of the shelf shortens the
    // page, so a box measured before the drop is a box measured on another
    // scroll position.
    const placed = await page.evaluate(() => {
      const boardEl = document.querySelector('.abh-profile-collage');
      const pinEl = document.querySelector('.abh-profile-pin');
      const boardRect = boardEl.getBoundingClientRect();
      const pinRect = pinEl.getBoundingClientRect();
      return {
        x: ((pinRect.left + pinRect.width / 2 - boardRect.left) / boardRect.width) * 100,
        y: ((pinRect.top + pinRect.height / 2 - boardRect.top) / boardRect.height) * 100,
      };
    });
    expect(Math.abs(placed.x - wantedX)).toBeLessThan(2);
    expect(Math.abs(placed.y - wantedY)).toBeLessThan(4);

    const x = Number(await pin.getAttribute('data-x'));
    const y = Number(await pin.getAttribute('data-y'));
    await savePinboard(page);
    await expect(page.getByRole('link', { name: 'Edit', exact: true })).toBeVisible();

    // Save is what makes the drop a fact: a fresh page reads it back.
    await page.goto('/members/abhplay1/');
    const saved = page.locator('.abh-profile-pin');
    await expect(saved).toHaveCount(1);
    expect(Math.abs(Number(await saved.getAttribute('data-x')) - x)).toBeLessThan(0.5);
    expect(Math.abs(Number(await saved.getAttribute('data-y')) - y)).toBeLessThan(0.5);
  });

  test('the board holds its place when the shelf empties and fills', async ({ page }) => {
    seed({ ABH_PINS: 1, ABH_PLACED: 0, ABH_LIBRARY: 1 });

    await signIn(page, MEMBER);
    await page.goto('/library/?tab=pinboard&edit=1');

    const board = page.locator('.abh-profile-collage');
    await board.scrollIntoViewIfNeeded();
    const shelfItem = page.locator('.abh-profile-shelf-item').first();
    await expect(shelfItem).toBeVisible();

    // The pointer cares about the viewport: a strip that collapsed would slide
    // the board — and the poster just dropped on it — out from under the hand
    // that let go. Document Y also moves when chrome above the fold is
    // overflow-anchored, which is not a jump the reader sees.
    const measure = () =>
      page.evaluate(() => {
        const boardEl = document.querySelector('.abh-profile-collage');
        const listEl = document.querySelector('.abh-profile-shelf-list');
        return {
          boardViewTop: Math.round(boardEl.getBoundingClientRect().top),
          stripH: Math.round(listEl.getBoundingClientRect().height),
        };
      });

    const before = await measure();

    const itemBox = await shelfItem.boundingBox();
    const boardBox = await board.boundingBox();
    await page.mouse.move(itemBox.x + itemBox.width / 2, itemBox.y + itemBox.height / 2);
    await page.mouse.down();
    await page.mouse.move(itemBox.x + itemBox.width / 2, itemBox.y + itemBox.height / 2 + 40, { steps: 4 });
    await page.mouse.move(boardBox.x + boardBox.width * 0.4, boardBox.y + boardBox.height * 0.4, { steps: 8 });
    await page.mouse.up();
    await expect(page.locator('.abh-profile-pin')).toHaveCount(1);
    await expect(page.locator('.abh-profile-shelf-item')).toHaveCount(0);

    // The shelf is empty now. The board sits under it, so a strip that collapses
    // to nothing would drag the board — and the poster just dropped on it — out
    // from under the pointer that let go.
    const emptied = await measure();
    expect(Math.abs(emptied.boardViewTop - before.boardViewTop)).toBeLessThan(2);
    expect(Math.abs(emptied.stripH - before.stripH)).toBeLessThan(2);

    // Shelving the pin again fills the strip, and the board still must not move.
    // Click in place: tap() scrolls the pin to the viewport center, which is a
    // test-driver jump rather than the board sliding under the pointer.
    const pin = page.locator('.abh-profile-pin').first();
    const pinBox = await pin.boundingBox();
    await page.mouse.click(pinBox.x + pinBox.width / 2, pinBox.y + pinBox.height / 2);
    const putBack = page.locator('.abh-profile-pin-tools').getByRole('button', { name: 'Put back on shelf' });
    await expect(putBack).toBeVisible();
    const putBox = await putBack.boundingBox();
    await page.mouse.click(putBox.x + putBox.width / 2, putBox.y + putBox.height / 2);
    await expect(page.locator('.abh-profile-shelf-item')).toHaveCount(1);

    const refilled = await measure();
    const slack = mobileNav(page) ? 16 : 2;
    expect(Math.abs(refilled.boardViewTop - before.boardViewTop)).toBeLessThan(slack);
    expect(Math.abs(refilled.stripH - before.stripH)).toBeLessThan(slack);
  });

  test('an empty shelf says the shelf is empty, not the board', async ({ page }) => {
    seed({ ABH_PINS: 2, ABH_PLACED: 2, ABH_LIBRARY: 2 });

    await signIn(page, MEMBER);
    await page.goto('/library/?tab=pinboard&edit=1');

    await expect(page.locator('.abh-profile-pin')).toHaveCount(2);
    await expect(page.locator('.abh-profile-shelf-item')).toHaveCount(0);

    // The message belongs to the shelf and shares the strip's row, so it must
    // not read as a claim about the board above it, which the reader can see is
    // holding two pins.
    const empty = page.locator('.abh-profile-shelf .abh-profile-empty');
    await expect(empty).toBeVisible();
    await expect(empty).toHaveText('Nothing on the shelf yet.');
    await expect(empty).not.toContainText(/nothing pinned/i);
    // ...and it takes no room of its own: the strip below it is not pushed down.
    const rows = await page.evaluate(() => {
      const shelf = document.querySelector('.abh-profile-shelf');
      const list = document.querySelector('.abh-profile-shelf-list');
      const note = document.querySelector('.abh-profile-shelf .abh-profile-empty');
      return {
        shelfH: Math.round(shelf.getBoundingClientRect().height),
        listH: Math.round(list.getBoundingClientRect().height),
        noteH: Math.round(note.getBoundingClientRect().height),
      };
    });
    // Heading, then one poster's worth of strip: the note overlays that strip.
    expect(rows.shelfH - rows.listH).toBeLessThan(40);
    expect(rows.noteH).toBeLessThan(rows.listH);
  });

  test('the pin tools raise, zoom and shelve a pin', async ({ page }) => {
    seed({ ABH_PINS: 1, ABH_PLACED: 1, ABH_LIBRARY: 1 });

    await signIn(page, MEMBER);
    await page.goto('/library/?tab=pinboard&edit=1');

    const pin = page.locator('.abh-profile-pin').first();
    await expect(pin).toBeVisible();
    const tools = page.locator('.abh-profile-pin-tools');
    await expect(tools).toBeHidden();

    await tap(pin);
    await expect(tools).toBeVisible();

    const z = Number(await pin.getAttribute('data-z'));
    await tap(tools.getByRole('button', { name: 'Bring forward' }));
    await expect.poll(async () => Number(await pin.getAttribute('data-z'))).toBeGreaterThan(z);

    const w = Number(await pin.getAttribute('data-w'));
    await tap(tools.getByRole('button', { name: 'Zoom in' }));
    await expect.poll(async () => Number(await pin.getAttribute('data-w'))).toBeGreaterThan(w);
    await tap(tools.getByRole('button', { name: 'Zoom out' }));
    await expect.poll(async () => Number(await pin.getAttribute('data-w'))).toBeLessThan(w + 1);

    // Putting a pin back on the shelf takes it off the board without losing it.
    await tap(tools.getByRole('button', { name: 'Put back on shelf' }));
    await expect(page.locator('.abh-profile-pin')).toHaveCount(0);
    await expect(page.locator('.abh-profile-shelf-item')).toHaveCount(1);
    await expect(page.locator('.abh-profile-shelf-count')).toHaveText('1 of 99');

    await tap(page.getByRole('button', { name: 'Save', exact: true }));
    await expect(page.getByRole('link', { name: 'Edit', exact: true })).toBeVisible();
    await page.goto('/members/abhplay1/');
    await expect(page.locator('.abh-profile-pin')).toHaveCount(0);
  });

  test('Clear sweeps the board onto the shelf and Undo puts it back', async ({ page }) => {
    seed({ ABH_PINS: 2, ABH_PLACED: 1, ABH_LIBRARY: 0 });

    await signIn(page, MEMBER);
    await page.goto('/library/?tab=pinboard&edit=1');

    await expect(page.locator('.abh-profile-pin')).toHaveCount(1);
    await expect(page.locator('.abh-profile-shelf-item')).toHaveCount(1);
    const undo = page.getByRole('button', { name: 'Undo' });
    await expect(undo).toBeHidden();

    await tap(page.getByRole('button', { name: 'Clear' }));
    await expect(page.locator('.abh-profile-pin')).toHaveCount(0);
    await expect(page.locator('.abh-profile-shelf-item')).toHaveCount(2);
    // A cleared pin is not an unpinned one: the board empties, the pins stay.
    await expect(page.locator('.abh-profile-shelf-count')).toHaveText('2 of 99');
    await expect(undo).toBeVisible();

    await tap(undo);
    await expect(page.locator('.abh-profile-pin')).toHaveCount(1);
    await expect(page.locator('.abh-profile-shelf-item')).toHaveCount(1);
    await expect(undo).toBeHidden();
  });

  test('Shuffle rearranges pictures already on the pinboard', async ({ page }) => {
    seed({ ABH_PINS: 3, ABH_PLACED: 3, ABH_LIBRARY: 0 });

    await signIn(page, MEMBER);
    await page.goto('/library/?tab=pinboard&edit=1');

    const pins = page.locator('.abh-profile-pin');
    await expect(pins).toHaveCount(3);
    const shuffle = page.getByRole('button', { name: 'Shuffle', exact: true });
    await expect(shuffle).toBeVisible();
    const before = await pins.evaluateAll((els) =>
      els.map((el) => [el.getAttribute('data-pin-id'), el.getAttribute('data-x'), el.getAttribute('data-y')].join(':')).join('|')
    );

    await tap(shuffle);
    await expect.poll(async () =>
      pins.evaluateAll((els) =>
        els.map((el) => [el.getAttribute('data-pin-id'), el.getAttribute('data-x'), el.getAttribute('data-y')].join(':')).join('|')
      )
    ).not.toBe(before);

    await tap(page.getByRole('button', { name: 'Undo' }));
    await expect.poll(async () =>
      pins.evaluateAll((els) =>
        els.map((el) => [el.getAttribute('data-pin-id'), el.getAttribute('data-x'), el.getAttribute('data-y')].join(':')).join('|')
      )
    ).toBe(before);
  });

  test('Pull images from saved movies stocks the shelf from the member library', async ({ page }) => {
    const library = wp('library-seed', { ABH_ROWS: 2, ABH_WATCHED: 1 });
    expect(library.rows).toHaveLength(2);
    // A saved empty board, so Pull images is not fighting auto-placed stills
    // from the library seed above.
    seed({ ABH_PINS: 0 });

    await signIn(page, MEMBER);
    await page.goto('/library/?tab=pinboard&edit=1');

    const items = page.locator('.abh-profile-shelf-item');
    await expect(items).toHaveCount(0);
    await expect(page.locator('.abh-profile-empty')).toBeVisible();
    await expect(page.locator('.abh-profile-shelf-count')).toHaveText('0 of 99');

    await tap(page.getByRole('button', { name: 'Pull images from saved movies' }));
    await expect(items.first()).toBeVisible({ timeout: 15_000 });
    const pulled = await items.count();
    expect(pulled).toBeGreaterThan(0);
    await expect(page.locator('.abh-profile-shelf-item.is-still')).toHaveCount(pulled);
    await expect(page.locator('.abh-profile-shelf-item:not(.is-still)')).toHaveCount(0);
    await expect(page.locator('.abh-profile-shelf-count')).toHaveText(`${pulled} of 99`);
    await expect(page.locator('.abh-profile-empty')).toBeHidden();
    // Nothing is placed by the pull: it stocks the shelf for the member to place.
    await expect(page.locator('.abh-profile-pin')).toHaveCount(0);

    // Pulling again does not stock the same picture twice.
    await tap(page.getByRole('button', { name: 'Pull images from saved movies' }));
    await expect
      .poll(async () => {
        const srcs = await items.evaluateAll((els) => els.map((el) => el.getAttribute('data-src')));
        return new Set(srcs).size === srcs.length;
      })
      .toBe(true);
  });

  test('a visitor is told the film behind each pin', async ({ browser }, testInfo) => {
    const seeded = seed({ ABH_PINS: 1, ABH_PLACED: 1, ABH_LIBRARY: 1 });
    expect(seeded.placed).toBe(1);

    const ownerContext = await newAbhContext(browser, testInfo);
    const otherContext = await newAbhContext(browser, testInfo);
    const owner = await ownerContext.newPage();
    const other = await otherContext.newPage();

    try {
      await signIn(owner, MEMBER);
      await signIn(other, OTHER);

      await other.goto('/members/abhplay1/');
      const pin = other.locator('.abh-profile-pin img');
      await expect(pin).toHaveCount(1);
      // The tooltip and the alt text both come from the library row the pin was
      // taken from, so a reader gets the film's name rather than a placeholder.
      await expect(pin).toHaveAttribute('title', seeded.titles[0]);
      await expect(pin).toHaveAttribute('alt', seeded.titles[0]);
      // Nothing on a visitor's copy of the board can be moved.
      await expect(other.locator('.abh-profile-pin-tools')).toHaveCount(0);
      await expect(other.locator('.abh-profile-pin-resize')).toHaveCount(0);
    } finally {
      await ownerContext.close();
      await otherContext.close();
    }
  });

  test('the pinboard editor still has Save when public profiles are off', async ({ page }) => {
    seed({ ABH_PINS: 1, ABH_PLACED: 1, ABH_LIBRARY: 1 });
    execFileSync(
      'docker',
      [
        'exec',
        'devkinsta_fpm',
        'wp',
        '--allow-root',
        '--path=/www/kinsta/public/anywherebuthollywood',
        'option',
        'update',
        'abh_social_enabled',
        '0',
      ],
      { encoding: 'utf8' }
    );
    try {
      await signIn(page, MEMBER);
      await page.goto('/library/?tab=pinboard&edit=1');
      await expect(page.locator('.abh-profile-library-bit')).toHaveCount(0);
      const save = page.locator('.abh-pinboard-toolbar .abh-profile-collage-save');
      await expect(save).toBeVisible();
      await tap(save);
      await expect(page).not.toHaveURL(/edit=1/);
      await expect(page.getByRole('link', { name: 'Edit', exact: true })).toBeVisible();
    } finally {
      execFileSync(
        'docker',
        [
          'exec',
          'devkinsta_fpm',
          'wp',
          '--allow-root',
          '--path=/www/kinsta/public/anywherebuthollywood',
          'option',
          'update',
          'abh_social_enabled',
          '1',
        ],
        { encoding: 'utf8' }
      );
    }
  });

  test('a new library film drops random stills onto an unedited pinboard', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 1, ABH_WATCHED: 1 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(seeded.rows.length).toBe(1);

    await signIn(page, MEMBER);
    await page.goto('/');
    const home = page.locator('.abh-home-pinboard');
    await expect(home).toBeVisible();
    await expect(home.locator('.abh-home-pinboard-empty')).toHaveCount(0);
    expect(await home.locator('.abh-profile-pin').count()).toBeGreaterThan(0);

    await page.goto('/library/?tab=pinboard');
    await expect(page.locator('.abh-library-pins.is-page .abh-profile-pin').first()).toBeVisible();
  });

  test('removing a film from the library takes its stills off the pinboard', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 2, ABH_WATCHED: 1 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    const before = wp('pinboard-dump');
    expect(before.pins).toBeGreaterThan(0);
    const tmdb = (before.tmdbs || []).find(Boolean);
    expect(tmdb).toBeTruthy();
    const other = (before.tmdbs || []).find((id) => id !== tmdb);

    const gone = wp('library-delete', { ABH_TMDB: tmdb });
    expect(gone.deleted).toBe(1);

    const after = wp('pinboard-dump');
    expect(after.tmdbs || []).not.toContain(tmdb);
    if (other) {
      expect(after.tmdbs).toContain(other);
    }

    await signIn(page, MEMBER);
    await page.goto('/');
    const home = page.locator('.abh-home-pinboard');
    await expect(home).toBeVisible();
    await expect(home.locator(`.abh-profile-pin[data-tmdb="${tmdb}"]`)).toHaveCount(0);
    if (!other) {
      await expect(home.locator('.abh-home-pinboard-empty')).toBeVisible();
    }

    await page.goto('/library/?tab=pinboard');
    await expect(page.locator(`.abh-library-pins .abh-profile-pin[data-tmdb="${tmdb}"]`)).toHaveCount(0);
  });

  test('an unsaved pinboard shows a random profile-sized crop on the homepage', async ({ page }) => {
    seed({ ABH_PINS: 6, ABH_PLACED: 6, ABH_LIBRARY: 6, ABH_BOARD_H: 129.41, ABH_AUTO: 1 });
    const dumped = wp('pinboard-dump');
    expect(dumped.auto).toBe(1);
    expect(dumped.board_h).toBeGreaterThan(50);

    await signIn(page, MEMBER);
    const wrap = page.locator('.abh-home-pinboard .abh-profile-collage-wrap');
    const readCrop = async () =>
      wrap.evaluate((el) => ({
        frame: el.getAttribute('data-abh-frame'),
        y: Number(getComputedStyle(el).getPropertyValue('--abh-frame-y')),
        view: Number(getComputedStyle(el).getPropertyValue('--abh-view-h')),
        board: Number(getComputedStyle(el).getPropertyValue('--abh-board-h')),
        ratio: el.getBoundingClientRect().height / el.getBoundingClientRect().width,
      }));

    await page.goto('/');
    await expect(wrap).toBeVisible();
    const first = await readCrop();
    expect(first.frame).toBe('auto');
    expect(first.view).toBeCloseTo(38.049, 1);
    expect(first.board).toBeGreaterThan(first.view + 10);
    expect(first.ratio).toBeCloseTo(624 / 1640, 2);
    expect(first.y).toBeGreaterThanOrEqual(0);

    const seen = new Set([first.y.toFixed(2)]);
    for (let i = 0; i < 6 && seen.size < 2; i += 1) {
      await page.reload();
      await expect(wrap).toBeVisible();
      const next = await readCrop();
      expect(next.frame).toBe('auto');
      expect(next.view).toBeCloseTo(38.049, 1);
      seen.add(next.y.toFixed(2));
    }
    expect(seen.size).toBeGreaterThan(1);
  });

  test('a saved pinboard keeps its profile crop on the homepage', async ({ page }) => {
    seed({ ABH_PINS: 6, ABH_PLACED: 6, ABH_LIBRARY: 6, ABH_BOARD_H: 129.41, ABH_FRAME_Y: 22 });
    const dumped = wp('pinboard-dump');
    expect(dumped.auto).toBe(0);
    expect(dumped.frame_y).toBe(22);

    await signIn(page, MEMBER);
    const wrap = page.locator('.abh-home-pinboard .abh-profile-collage-wrap');
    await page.goto('/');
    await expect(wrap).toHaveAttribute('data-abh-frame', 'saved');
    const y1 = await wrap.evaluate((el) => Number(getComputedStyle(el).getPropertyValue('--abh-frame-y')));
    expect(y1).toBeCloseTo(22, 1);
    await page.reload();
    const y2 = await wrap.evaluate((el) => Number(getComputedStyle(el).getPropertyValue('--abh-frame-y')));
    expect(y2).toBeCloseTo(22, 1);
  });

  test('a saved pinboard keeps its layout when another film is added', async ({ page }) => {
    const seeded = seed({ ABH_PINS: 2, ABH_PLACED: 2, ABH_LIBRARY: 0 });
    expect(seeded.placed).toBe(2);

    await signIn(page, MEMBER);
    await page.goto('/library/?tab=pinboard');
    const pins = page.locator('.abh-library-pins.is-page .abh-profile-pin');
    await expect(pins).toHaveCount(2);
    const before = await pins.evaluateAll((els) =>
      els.map((el) => [el.getAttribute('data-pin-id'), el.getAttribute('data-x'), el.getAttribute('data-y')].join(':')).join('|')
    );

    const extra = wp('library-seed', { ABH_ROWS: 1, ABH_WATCHED: 1 });
    if (extra.error) {
      throw new Error(extra.error);
    }

    await page.reload();
    await expect(pins).toHaveCount(2);
    const after = await pins.evaluateAll((els) =>
      els.map((el) => [el.getAttribute('data-pin-id'), el.getAttribute('data-x'), el.getAttribute('data-y')].join(':')).join('|')
    );
    expect(after).toBe(before);
  });

  test('clicking blank space on the homepage pinboard opens Pinboard', async ({ page }) => {
    seed({ ABH_PINS: 3, ABH_PLACED: 3, ABH_BOARD_H: 129, ABH_FRAME_Y: 0 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const home = page.locator('.abh-home-pinboard');
    const wrap = home.locator('.abh-profile-collage-wrap');
    const hit = home.locator('a.abh-home-pinboard-hit');
    await expect(hit).toHaveAttribute('href', /tab=pinboard/);
    await expect(wrap).toBeVisible();
    await wrap.evaluate((el) => el.scrollIntoView({ block: 'center', inline: 'nearest' }));
    await hit.click({ force: true });
    await expect(page).toHaveURL(/tab=pinboard/);
    await expect(page.locator('#abh-library-pinboard-label')).toHaveText('Pinboard');
  });

  test('clicking an empty homepage pinboard opens Pinboard', async ({ page }) => {
    seed({ ABH_PINS: 0 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const empty = page.locator('.abh-home-pinboard-empty');
    await expect(empty).toBeVisible();
    await expect(empty.locator('.abh-home-empty-copy')).toContainText('Stills from films you save land here.');
    const pinCta = empty.locator('.abh-home-empty-cta');
    await expect(pinCta).toHaveText('Open Pinboard');
    await expect(pinCta).toHaveAttribute('href', /tab=pinboard/);
    const hit = page.locator('.abh-home-pinboard a.abh-home-pinboard-hit');
    await expect(hit).toHaveAttribute('href', /tab=pinboard/);
    await empty.evaluate((el) => el.scrollIntoView({ block: 'center', inline: 'nearest' }));
    await hit.click({ force: true });
    await expect(page).toHaveURL(/tab=pinboard/);
    await expect(page.locator('#abh-library-pinboard-label')).toHaveText('Pinboard');
  });

  test('Share lives on the public profile, not the private pinboard', async ({ page }) => {
    seed({ ABH_PINS: 2, ABH_PLACED: 2, ABH_LIBRARY: 2 });
    await signIn(page, MEMBER);
    await page.goto('/library/?tab=pinboard');
    await expect(page.locator('.abh-library-loop-head [data-abh-share]')).toHaveCount(0);
    await expect(page.locator('.abh-library-loop-head .abh-mystuff-edit')).toHaveText('Edit');

    await page.goto('/members/abhplay1/');
    const permalink = /https:\/\/anywherebuthollywood\.com\/members\/abhplay1\/?/;
    await expect(page.locator('meta[property="og:url"]')).toHaveAttribute('content', permalink);
    const profileShare = page.locator('.abh-profile-actions [data-abh-share]');
    await expect(profileShare).toBeVisible();
    await expect(profileShare).toHaveAttribute('data-abh-share-url', permalink);
    await profileShare.evaluate((el) => {
      el.open = true;
    });
    const facebook = decodeURIComponent((await profileShare.locator('.abh-movie-share-facebook').getAttribute('href')) || '');
    expect(facebook).toContain('facebook.com/sharer');
    expect(facebook).toMatch(permalink);
    const threads = decodeURIComponent((await profileShare.locator('.abh-movie-share-threads').getAttribute('href')) || '');
    expect(threads).toMatch(permalink);
    expect(threads).toMatch(/pinboard/i);
    await expect(profileShare.locator('.abh-movie-share-copy')).toHaveAttribute('data-abh-copy', permalink);
  });
});
