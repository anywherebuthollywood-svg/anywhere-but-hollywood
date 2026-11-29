const { test, expect } = require('@playwright/test');
const { PASSWORD, dismissAdminEmailConfirm, expectNoStaffEditLinks, expectSignedOut, mobileNav, openAdminMenu, openDrawer, openFirstWriteup, signIn: signInAs, tap } = require('./support/nav');
const { execFileSync } = require('node:child_process');

const ADMIN = 'abhplayadmin';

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
      '/www/kinsta/public/anywherebuthollywood/tests/support/admin.php',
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
  await signInAs(page, ADMIN, PASSWORD, { clearCookies: true });
  await dismissAdminEmailConfirm(page);
  await page.goto('/');
  if (await mobileNav(page)) {
    await openDrawer(page);
    await expect(page.locator('#iot-menu-left a[data-abh-admin="1"]')).toBeVisible();
    return;
  }
  await expect(page.locator('.header-account-menu summary')).toBeVisible();
}

// The list table draws its bulk actions twice, once above the list and once
// below it, and a narrow screen hides the top pair. Drive whichever pair the
// screen shows.
function bulkToolbar(page) {
  return {
    actions: page
      .locator('#bulk-action-selector-top:visible, #bulk-action-selector-bottom:visible')
      .first(),
    apply: page.locator('#doaction:visible, #doaction2:visible').first(),
  };
}

test.describe('administrator', { tag: '@local' }, () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(60_000);

  test.beforeAll(() => {
    const result = wp('ensure');
    if (result.error) {
      throw new Error(result.error);
    }
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  test('an admin sees ABH Movies, Users, Settings, and Sign out', async ({ page }) => {
    await signIn(page);
    const menu = await openAdminMenu(page);
    await expectNoStaffEditLinks(menu);
    await expect(menu.getByRole('link', { name: 'ABH Movies', exact: true })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Users' })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Settings' })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Sign out' })).toBeVisible();

    await menu.getByRole('link', { name: 'Users' }).click();
    await expect(page).toHaveURL(/\/wp-admin\/users\.php/);
    await expect(page.getByRole('heading', { name: 'Users', level: 1 })).toBeVisible();

    await page.goto('/');
    const settings = await openAdminMenu(page);
    await settings.getByRole('link', { name: 'Settings' }).click();
    await expect(page).toHaveURL(/page=abh/);
    await expect(page.getByRole('heading', { name: 'ABH', level: 1 })).toBeVisible();
    await expect(page.locator('.nav-tab-active')).toHaveText('Writeup Drafts');

    await page.goto('/');
    const signOut = await openAdminMenu(page);
    await signOut.getByRole('link', { name: 'Sign out' }).click();
    await expect(page).toHaveURL((url) => url.pathname === '/');
    await expectSignedOut(page);
  });

  test('a writeup page offers Edit writeup under Admin', async ({ page }) => {
    await signIn(page);
    await openFirstWriteup(page);
    const menu = await openAdminMenu(page);
    const edit = menu.getByRole('link', { name: 'Edit writeup', exact: true });
    await expect(edit).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Edit movie' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit page' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit post' })).toHaveCount(0);
    await expect(edit).toHaveAttribute('href', /page=abh-compose-writeup/);
    await expect(edit).toHaveAttribute('href', /[?&]movie=\d+/);
    await edit.click();
    await expect(page).toHaveURL(/page=abh-compose-writeup/);
    await expect(page).toHaveURL(/[?&]movie=\d+/);
  });

  test('a category archive has no contextual edit link', async ({ page }) => {
    await signIn(page);
    await page.goto('/movies/cult/');
    await expect(page).toHaveURL(/\/movies\/cult\/?$/);
    await expect(page).toHaveTitle(/cult/i);
    const menu = await openAdminMenu(page);
    await expectNoStaffEditLinks(menu);
  });

  test('a catalog page offers Edit movie under Admin', async ({ page }) => {
    const catalog = wp('catalog-url');
    if (catalog.error) {
      throw new Error(catalog.error);
    }
    test.skip(!catalog.url, 'no catalog movie page is available');
    await signIn(page);
    await page.goto(catalog.url);
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
    const menu = await openAdminMenu(page);
    const edit = menu.getByRole('link', { name: 'Edit movie', exact: true });
    await expect(edit).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Edit writeup' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit page' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit post' })).toHaveCount(0);
    await expect(edit).toHaveAttribute('href', /page=abh-compose-writeup/);
    await expect(edit).toHaveAttribute('href', /[?&]movie=\d+/);
    await edit.click();
    await expect(page).toHaveURL(/page=abh-compose-writeup/);
    await expect(page).toHaveURL(/[?&]movie=\d+/);
  });

  test('a site page offers Edit page under Admin', async ({ page }) => {
    await signIn(page);
    await page.goto('/about/');
    await expect(page.getByRole('heading', { name: 'About', level: 1 })).toBeVisible();
    const menu = await openAdminMenu(page);
    const edit = menu.getByRole('link', { name: 'Edit page', exact: true });
    await expect(edit).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Edit writeup' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit movie' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit post' })).toHaveCount(0);
    await expect(edit).toHaveAttribute('href', /post\.php\?post=\d+/);
    await edit.click();
    await expect(page).toHaveURL(/post\.php\?post=\d+/);
    await expect(page).toHaveURL(/action=edit/);
  });

  test('the library page offers Edit page under Admin', async ({ page }) => {
    await signIn(page);
    await page.goto('/library/');
    await expect(page).toHaveURL(/\/library\/?(?:\?|$)/);
    const menu = await openAdminMenu(page);
    const edit = menu.getByRole('link', { name: 'Edit page', exact: true });
    await expect(edit).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Edit writeup' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit movie' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit post' })).toHaveCount(0);
    await expect(edit).toHaveAttribute('href', /post\.php\?post=\d+/);
    await edit.click();
    await expect(page).toHaveURL(/post\.php\?post=\d+/);
    await expect(page).toHaveURL(/action=edit/);
  });

  test('a blog post offers Edit post under Admin', async ({ page }) => {
    await signIn(page);
    await page.goto('/blog/');
    const cards = page.locator('#primary article.abh-blog-card');
    await expect(cards.first()).toBeVisible();
    await cards.first().locator('h2 a').click();
    await expect(page.locator('h1.entry-title')).toBeVisible();
    await expect(page.locator('h1.entry-title')).not.toHaveText('Blog');
    const menu = await openAdminMenu(page);
    const edit = menu.getByRole('link', { name: 'Edit post', exact: true });
    await expect(edit).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Edit writeup' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit movie' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit page' })).toHaveCount(0);
    await expect(edit).toHaveAttribute('href', /post\.php\?post=\d+/);
    await edit.click();
    await expect(page).toHaveURL(/post\.php\?post=\d+/);
    await expect(page).toHaveURL(/action=edit/);
  });

  test('ABH Movies opens the scheduled movie list', async ({ page }) => {
    await signIn(page);
    const menu = await openAdminMenu(page);
    await menu.getByRole('link', { name: 'ABH Movies', exact: true }).click();
    await expect(page).toHaveURL(/post_type=movie/);
    await expect(page).toHaveURL(/abh_list=scheduled/);
    await expect(page.getByRole('heading', { name: 'ABH Movies', exact: true, level: 1 })).toBeVisible();
    await expect(page.locator('ul.subsubsub a.current')).toContainText('Scheduled');
    await expect(page.locator('table.wp-list-table')).toBeVisible();
    // Landings read a live page, so the column rides the Published list alone;
    // the writeup column it sits beside stays on every list.
    const head = page.locator('table.wp-list-table thead');
    await expect(head.locator('th#abh_landings')).toHaveCount(0);
    await expect(head.locator('th#abh_writeup')).toHaveCount(1);
  });

  test('only the Published list carries the Landings column', async ({ page }) => {
    await signIn(page);

    // Every list the Movies menu can open, Published aside: the empty one is
    // the unfiltered list WordPress shows by default.
    const lists = ['', 'catalog', 'pending', 'scheduled', 'facebook', 'has_media', 'no_media'];
    for (const list of lists) {
      const url = `/wp-admin/edit.php?post_type=movie${list ? `&abh_list=${list}` : ''}`;
      await page.goto(url);
      await expect(page.locator('table.wp-list-table thead th#abh_landings'), url).toHaveCount(0);
    }

    await page.goto('/wp-admin/edit.php?post_type=movie&abh_list=on_site');
    await expect(page.locator('table.wp-list-table thead th#abh_landings')).toHaveCount(1);
  });

  test('the movie list shows Landings and sorts by them', async ({ page }) => {
    const seed = wp('landings-setup');
    if (seed.error) {
      throw new Error(seed.error);
    }

    try {
      await signIn(page);
      await page.goto(
        '/wp-admin/edit.php?post_type=movie&abh_list=on_site&orderby=abh_landings&order=desc'
      );

      const table = page.locator('table.wp-list-table');
      await expect(table).toBeVisible();
      await expect(table.locator('thead th#abh_landings')).toHaveText('Landings');

      // Every heading this plugin adds carries its explanation on hover: one
      // short sentence each, and the disc count goes by Media now, in the
      // heading and in the filters.
      const heads = {
        abh_writeup: 'Where the writeup stands: Catalog, Draft, Needs Approval, Scheduled or Published.',
        abh_photos: 'How many photos are in the writeup gallery.',
        abh_media: 'How many disc editions are on file for the film.',
        abh_facebook: 'Where the writeup’s Facebook post stands: Posted, When live or Not posted.',
        abh_landings:
          'Movie page opens in the last 90 days and how many different people were behind them: total/unique.',
      };
      for (const [column, help] of Object.entries(heads)) {
        await expect(table.locator(`thead th#${column} span[title]`)).toHaveAttribute('title', help);
      }
      await expect(table.locator('thead th#abh_media')).toContainText('Media');
      await expect(table.locator('thead th#abh_media')).not.toContainText('Physical');
      await expect(page.locator('ul.subsubsub')).toContainText('Has Media');
      await expect(page.locator('ul.subsubsub')).not.toContainText('Physical Media');

      // Seeded above every other total in the window, so descending landings
      // puts it first, and the cell is that same sum with its head count.
      const row = page.locator('#the-list tr').first();
      await expect(row).toHaveAttribute('id', `post-${seed.id}`);
      const cell = row.locator('td.column-abh_landings');
      await expect(cell).toHaveText(seed.cell);
      await expect(cell.locator('strong')).toHaveAttribute(
        'title',
        new RegExp(
          `facebook ${seed.facebook} · direct 7 · ${seed.days} days · ${seed.unique} unique of ${seed.total}`
        )
      );

      // Quick Edit redraws a row in a request of its own, with no list in the
      // URL: the box posts the list back, so a Published row keeps the column.
      await row.hover();
      if (await mobileNav(page)) {
        await tap(row.locator('.toggle-row'));
      }
      await tap(row.locator('button.editinline'));
      const editor = page.locator(`#edit-${seed.id}`);
      await expect(editor).toBeVisible();
      await editor.locator('button.save').click();

      // The edit row goes only when the save lands, so this waits for the row
      // the server drew back rather than reading the one still on screen.
      // The row the server drew back keeps the cell where it was. What the cell
      // says is its own question: the figure comes from the screen's batch read,
      // and Quick Edit asks for a single row.
      await expect(editor).toHaveCount(0);
      await expect(page.locator('table.wp-list-table thead th#abh_landings')).toHaveCount(1);
      await expect(page.locator(`#post-${seed.id} td.column-abh_landings`)).toHaveCount(1);
    } finally {
      wp('landings-cleanup');
    }
  });

  test('Offers is an admin Movies screen that credits JustWatch via TMDB', async ({ page }) => {
    await signIn(page);
    await page.goto('/wp-admin/edit.php?post_type=movie&page=abh-offers');
    await expect(page.getByRole('heading', { name: 'Offers', level: 1 })).toBeVisible();
    await expect(page.getByLabel('TMDB id')).toBeVisible();
    await expect(page.getByText(/Credit JustWatch by linking the TMDB watch URL/)).toBeVisible();
  });

  test('settings tabs open their own forms', async ({ page }) => {
    await signIn(page);
    await page.goto('/wp-admin/options-general.php?page=abh-claude');
    await expect(page).toHaveURL(/page=abh/);
    await expect(page).toHaveURL(/tab=writeups/);
    await expect(page.getByRole('heading', { name: 'ABH', level: 1 })).toBeVisible();
    await expect(page.locator('.nav-tab-active')).toHaveText('Writeup Drafts');
    await expect(page.getByLabel('Anthropic API Key')).toBeVisible();

    const tabs = [
      ['Facebook Writeups', 'facebook', 'Facebook Page ID'],
      ['Google Sign-In', 'google', 'Client ID'],
      ['Analytics', 'analytics', 'Measurement ID'],
      // Weekly Digest is not in this checkout: digest.php and its settings tab
      // live on the unmerged `weekly-digest-email` branch. Add the row back
      // with that branch rather than asserting a tab the plugin never draws.
      ['Social', 'social', 'Enable public profiles and follow'],
      ['First run', 'first-run', 'Prompt 1', true],
    ];
    for (const [name, tab, field, exact] of tabs) {
      await page.locator('.abh-settings-tabs').getByRole('link', { name, exact: true }).click();
      await expect(page).toHaveURL(new RegExp(`tab=${tab}`));
      await expect(page.locator('.nav-tab-active')).toHaveText(name);
      await expect(page.getByLabel(field, exact ? { exact: true } : {})).toBeVisible();
    }
  });

  test('Quick Edit keeps a go-live time that is not the site clock', async ({ page }) => {
    const scheduled = wp('schedule-setup');
    if (scheduled.error) {
      throw new Error(scheduled.error);
    }

    await signIn(page);
    await page.goto(
      `/wp-admin/edit.php?post_type=movie&abh_list=scheduled&s=${encodeURIComponent(scheduled.title)}`
    );
    const row = page.locator(`#post-${scheduled.id}`);
    await expect(row).toBeVisible();
    await expect(row.locator('.abh-schedule-when')).toHaveText(scheduled.fromLabel);

    await row.hover();
    if (await mobileNav(page)) {
      await tap(row.locator('.toggle-row'));
    }
    await tap(row.locator('button.editinline'));
    const editor = page.locator(`#edit-${scheduled.id}`);
    await expect(editor).toBeVisible();
    const goLive = editor.locator('input[name="abh_writeup_hold_at"]');
    await expect(goLive).toBeVisible();
    await goLive.fill(scheduled.pinWhen);
    await editor.locator('button.save').click();

    await expect(page.locator(`#post-${scheduled.id}`)).toBeVisible();
    await expect(page.locator(`#post-${scheduled.id} .abh-schedule-when`)).toHaveText(scheduled.pinLabel);

    // The Scheduled queue leaves the Landings column out, and the row that comes
    // back from Quick Edit keeps that shape.
    await expect(page.locator('table.wp-list-table thead th#abh_landings')).toHaveCount(0);
    await expect(page.locator(`#post-${scheduled.id} td.column-abh_landings`)).toHaveCount(0);

    const saved = wp('schedule-check');
    if (saved.error) {
      throw new Error(saved.error);
    }
    expect(saved.when).toBe(scheduled.pinWhen);
    expect(saved.hold).toBe(scheduled.pinTs);
    expect(saved.fbWhen).toBe(scheduled.pinWhen);
  });

  test('Quick Edit saves a go-live time on the Published list', async ({ page }) => {
    // The Published screen is the one staff work from, and a film on the
    // schedule is a published post holding a go-live time, so its row is drawn
    // here as well as under Scheduled. Quick Edit has to work from this screen
    // too, and the save has to keep the time it was handed.
    const scheduled = wp('schedule-setup');
    if (scheduled.error) {
      throw new Error(scheduled.error);
    }

    try {
      await signIn(page);
      await page.goto(
        `/wp-admin/edit.php?post_type=movie&post_status=publish&s=${encodeURIComponent(scheduled.title)}`
      );
      const row = page.locator(`#post-${scheduled.id}`);
      await expect(row).toBeVisible();

      await row.hover();
      if (await mobileNav(page)) {
        await tap(row.locator('.toggle-row'));
      }
      await tap(row.locator('button.editinline'));
      const editor = page.locator(`#edit-${scheduled.id}`);
      await expect(editor).toBeVisible();
      await expect(editor.locator('input[name="post_title"]')).not.toHaveValue('');

      // The box draws the film's own go-live time, and the save keeps it.
      const goLive = editor.locator('input[name="abh_writeup_hold_at"]');
      await expect(goLive).toBeVisible();
      await goLive.fill(scheduled.pinWhen);
      await editor.locator('button.save').click();
      await expect(editor).toHaveCount(0);

      const saved = wp('schedule-check');
      if (saved.error) {
        throw new Error(saved.error);
      }
      expect(saved.when).toBe(scheduled.pinWhen);
      expect(saved.hold).toBe(scheduled.pinTs);
      // Quick Edit leaves the writeup where it was: still published.
      expect(saved.status).toBe('publish');

      await page.reload();
      await expect(page.locator(`#the-list #post-${scheduled.id}`)).toBeVisible();
    } finally {
      wp('schedule-cleanup');
    }
  });

  test('a locked row keeps Quick Edit off the screen until the lock goes', async ({ page }) => {
    // A film somebody else is editing is drawn locked: core greys the row and
    // takes Quick Edit and Trash off it (list-tables.css hides .row-actions
    // .inline on a locked row), so the control is in the page but cannot be
    // clicked. That reads as Quick Edit being broken on the Published list
    // when a second session on the same film is holding the lock.
    const scheduled = wp('schedule-setup');
    if (scheduled.error) {
      throw new Error(scheduled.error);
    }

    try {
      const locked = wp('schedule-lock');
      if (locked.error) {
        throw new Error(locked.error);
      }
      // The lock is real before anything is clicked: the screen and the
      // heartbeat read the same meta.
      expect(locked.check).toBe(locked.holder);

      await signIn(page);
      await page.goto(
        `/wp-admin/edit.php?post_type=movie&post_status=publish&s=${encodeURIComponent(scheduled.title)}`
      );
      const row = page.locator(`#post-${scheduled.id}`);
      await expect(row).toBeVisible();
      await expect(row).toHaveClass(/wp-locked/);
      await expect(row.locator('.locked-info')).toContainText('is currently editing');

      // Quick Edit is in the page and hidden, not gone, so its absence is a
      // lock being held rather than a list that failed to build.
      await expect(row.locator('.row-actions .editinline')).toHaveCount(1);
      await expect(row.locator('.row-actions .inline')).toBeHidden();
      await row.hover();
      if (await mobileNav(page)) {
        await tap(row.locator('.toggle-row'));
      }
      await expect(row.locator('.editinline')).toBeHidden();
      // The plain Edit link stays: the row is refused Quick Edit, not the film.
      await expect(row.locator('.row-actions .edit a')).toBeVisible();

      // The other session closes the editor, and the next load offers it again.
      const unlocked = wp('schedule-unlock');
      if (unlocked.error) {
        throw new Error(unlocked.error);
      }
      expect(unlocked.check).toBe(0);
      await page.reload();
      const free = page.locator(`#post-${scheduled.id}`);
      await expect(free).not.toHaveClass(/wp-locked/);
      await free.hover();
      if (await mobileNav(page)) {
        await tap(free.locator('.toggle-row'));
      }
      await tap(free.locator('button.editinline'));
      const editor = page.locator(`#edit-${scheduled.id}`);
      await expect(editor).toBeVisible();
      await expect(editor.locator('input[name="post_title"]')).not.toHaveValue('');
      await tap(editor.locator('button.cancel'));
      await expect(editor).toHaveCount(0);
    } finally {
      wp('schedule-cleanup');
    }
  });

  test('Quick Edit moves a scheduled writeup to Draft and leaves the film page up', async ({ page }) => {
    const scheduled = wp('schedule-setup');
    if (scheduled.error) {
      throw new Error(scheduled.error);
    }

    await signIn(page);
    await page.goto(
      `/wp-admin/edit.php?post_type=movie&abh_list=scheduled&s=${encodeURIComponent(scheduled.title)}`
    );
    const row = page.locator(`#post-${scheduled.id}`);
    await expect(row).toBeVisible();
    await expect(row.locator('.abh-schedule-when')).toHaveText(scheduled.fromLabel);

    // A film on the schedule is a published post with a go-live time, so its
    // Quick Edit box draws the Go Live field. Status still has the last word:
    // Writeup draft takes the writeup off the schedule rather than pinning it.
    await row.hover();
    if (await mobileNav(page)) {
      await tap(row.locator('.toggle-row'));
    }
    await tap(row.locator('button.editinline'));
    const editor = page.locator(`#edit-${scheduled.id}`);
    await expect(editor).toBeVisible();
    await editor.locator('select[name="_status"]').selectOption('abh_writeup_draft');
    await expect(editor.locator('input[name="abh_writeup_pending_at"]')).toBeVisible();
    await editor.locator('button.save').click();

    // Quick Edit redraws the one row it saved, so the row stays on screen until
    // the next load, the way any status change does. The edit row goes only when
    // the save lands; the reload is what asks the list again.
    await expect(editor).toHaveCount(0);
    await page.reload();
    await expect(page.locator(`#the-list #post-${scheduled.id}`)).toHaveCount(0);
    await expect(page.locator('#the-list tr').first()).toBeVisible();

    const saved = wp('schedule-check');
    if (saved.error) {
      throw new Error(saved.error);
    }
    expect(saved.draft).toBe('1');
    // A writeup draft is not a WordPress draft: the movie page stays up.
    expect(saved.status).toBe('publish');
    expect(saved.hold).toBe(scheduled.fromTs);

    // The moved writeup lands under Draft, labelled for what it is.
    await page.goto(
      `/wp-admin/edit.php?post_type=movie&post_status=draft&s=${encodeURIComponent(scheduled.title)}`
    );
    const drafted = page.locator(`#post-${scheduled.id}`);
    await expect(drafted).toBeVisible();
    await expect(drafted.locator('.post-state')).toContainText('Writeup draft');
  });

  test('Bulk Edit moves a scheduled writeup to Draft and leaves the film page up', async ({ page }) => {
    const scheduled = wp('schedule-setup');
    if (scheduled.error) {
      throw new Error(scheduled.error);
    }

    await signIn(page);
    await page.goto(
      `/wp-admin/edit.php?post_type=movie&abh_list=scheduled&s=${encodeURIComponent(scheduled.title)}`
    );
    await expect(page.locator(`#post-${scheduled.id}`)).toBeVisible();

    // Bulk edit posts over GET, so the plugin has to read the request, not $_POST,
    // and a film already on the schedule has to end up drafted rather than pinned.
    const bulk = bulkToolbar(page);
    await page.locator(`#cb-select-${scheduled.id}`).check();
    await bulk.actions.selectOption('edit');
    await bulk.apply.click();
    await expect(page.locator('#bulk-edit')).toBeVisible();
    await page.selectOption('#bulk-edit select[name="_status"]', 'abh_writeup_draft');
    await page.click('#bulk_edit');
    await page.waitForLoadState('load');

    // The writeup is a draft, so the film leaves the Scheduled list.
    await expect(page.locator(`#the-list #post-${scheduled.id}`)).toHaveCount(0);

    const saved = wp('schedule-check');
    if (saved.error) {
      throw new Error(saved.error);
    }
    expect(saved.draft).toBe('1');
    // A writeup draft is not a WordPress draft: the movie page stays up.
    expect(saved.status).toBe('publish');
  });

  test('Move writeup to Draft in the bulk menu takes a scheduled film off the schedule', async ({ page }) => {
    const scheduled = wp('schedule-setup');
    if (scheduled.error) {
      throw new Error(scheduled.error);
    }

    await signIn(page);
    await page.goto(
      `/wp-admin/edit.php?post_type=movie&abh_list=scheduled&s=${encodeURIComponent(scheduled.title)}`
    );
    await expect(page.locator(`#post-${scheduled.id}`)).toBeVisible();

    const bulk = bulkToolbar(page);
    await page.locator(`#cb-select-${scheduled.id}`).check();
    await bulk.actions.selectOption('abh_writeup_draft');
    await bulk.apply.click();
    await page.waitForLoadState('load');

    await expect(page.locator('.notice-success')).toContainText(
      'Moved 1 writeup to Draft. The movie pages stay up.'
    );
    await expect(page.locator(`#the-list #post-${scheduled.id}`)).toHaveCount(0);

    const saved = wp('schedule-check');
    if (saved.error) {
      throw new Error(saved.error);
    }
    expect(saved.draft).toBe('1');
    expect(saved.status).toBe('publish');

    // The moved writeup lands under Draft, labelled for what it is.
    await page.goto(
      `/wp-admin/edit.php?post_type=movie&post_status=draft&s=${encodeURIComponent(scheduled.title)}`
    );
    const drafted = page.locator(`#post-${scheduled.id}`);
    await expect(drafted).toBeVisible();
    await expect(drafted.locator('.post-state')).toContainText('Writeup draft');
  });

  test('Quick Edit opens when the list row handler is gone', async ({ page }) => {
    await signIn(page);
    await page.goto('/wp-admin/edit.php?post_type=movie&abh_list=on_site');
    const row = page.locator('#the-list tr[id^="post-"]').first();
    await expect(row).toBeVisible();
    const id = (await row.getAttribute('id')).replace('post-', '');

    // A list page can come back with its row handler detached — a tab left open
    // across a deploy did exactly that, and its Quick Edit click was answered by
    // nothing at all: no box, no request, no error. The plugin keeps its own
    // listener so that click still opens the editor.
    await page.evaluate(() => window.jQuery('#the-list').off('click', '.editinline'));

    await row.hover();
    if (await mobileNav(page)) {
      await tap(row.locator('.toggle-row'));
    }
    await tap(row.locator('button.editinline'));
    const editor = page.locator(`#edit-${id}`);
    await expect(editor).toBeVisible();
    await expect(editor.locator('input[name="post_title"]')).not.toHaveValue('');
    await tap(editor.locator('button.cancel'));
    await expect(editor).toHaveCount(0);
  });


  test('homepage uses today when go-live leaves a leftover future stamp', async ({ page }) => {
    const setup = wp('go-live-stamp-setup');
    if (setup.error) {
      throw new Error(setup.error);
    }
    expect(setup.beforeDate).not.toBe(setup.today);

    try {
      await page.goto('/featured/');
      const card = page.locator('#primary article.type-movie').filter({ hasText: setup.title });
      await expect(card.locator('h2.entry-title')).toHaveText(setup.title);
      // Featured cards date from the post, so a leftover future stamp in
      // abh_fb_post_time never paints on the homepage.
      await expect(card.locator('.entry-meta')).toHaveText(setup.today);

      const live = wp('go-live-stamp-run');
      if (live.error) {
        throw new Error(live.error);
      }
      expect(live.afterDate).toBe(setup.today);

      await page.goto('/featured/');
      const updated = page.locator('#primary article.type-movie').filter({ hasText: setup.title });
      await expect(updated.locator('h2.entry-title')).toHaveText(setup.title);
      await expect(updated.locator('.entry-meta')).toHaveText(setup.today);
    } finally {
      wp('go-live-stamp-cleanup');
    }
  });

  test('compose opens and manual entry stays on the page', async ({ page }) => {
    await signIn(page);
    await page.goto('/wp-admin/options-general.php?page=abh&tab=writeups');
    await page.locator('.wrap a.button', { hasText: 'Compose' }).click();
    await expect(page).toHaveURL(/page=abh-compose-writeup/);
    await expect(page.getByRole('heading', { name: 'Compose', level: 1 })).toBeVisible();
    await expect(page.getByRole('radio', { name: 'From TMDB' })).toBeChecked();

    await page.getByRole('radio', { name: 'Manual Entry' }).click();
    await expect(page.locator('.abh-compose-wrap')).toHaveClass(/is-manual-entry/);
    await expect(page.locator('.abh-write-one-manual-copy')).toContainText('Nothing here is sent to Claude.');
    await expect(page.locator('#abh_tmdb_query')).toBeHidden();
    await expect(page.getByLabel('Title')).toBeVisible();
  });

  test('Users lists Date Joined, Confirmed, Library, and Pages Created', async ({ page }) => {
    await signIn(page);
    await page.goto(`/wp-admin/users.php?s=${encodeURIComponent(ADMIN)}`);
    await expect(page.locator('#abh_joined')).toContainText('Date Joined');
    await expect(page.locator('#abh_confirmed')).toContainText('Confirmed');
    await expect(page.locator('#abh_library')).toContainText('Library');
    await expect(page.locator('#abh_pages_created')).toContainText('Pages Created');
    const row = page.locator('#the-list tr').filter({ hasText: ADMIN });
    if (await mobileNav(page)) {
      await tap(row.locator('.toggle-row'));
    }
    await expect(row.locator('.column-abh_joined')).toBeVisible();
    await expect(row.locator('.column-abh_confirmed')).toContainText('Yes');
    await expect(row.locator('.column-abh_library')).toHaveText('0');
    await expect(row.locator('.column-abh_pages_created')).toHaveText('0');
  });

  test('the next free compose slot is a 9:00 or 3:00 pattern time', () => {
    const check = wp('pattern-slot');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.clocks).toEqual(expect.arrayContaining(['09:00', '15:00']));
    expect(check.first).toMatch(/T(09|15):00$/);
    expect(check.second).toMatch(/T(09|15):00$/);
    expect(check.second).not.toBe(check.first);
    expect(check.second > check.first).toBe(true);
    const firstClock = check.first.slice(-5);
    const secondClock = check.second.slice(-5);
    expect(check.clocks).toContain(firstClock);
    expect(check.clocks).toContain(secondClock);
  });

  test('a draft that echoes a source is flagged, and a short echo is not', () => {
    const check = wp('borrow-check');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.copy.count).toBe(1);
    expect(check.copy.words).toBe(17);
    expect(check.copy.start).toBe(5);
    expect(check.copy.source).toBe('the fixture source');
    expect(check.copy.text).toMatch(/^ON AN ISLAND OFF THE COAST OF MAINE/);
    // Ten shared words stay quiet at the default bar and show up when it drops.
    expect(check.short.atDefault).toBe(0);
    expect(check.short.atEight).toBe(1);
    expect(check.short.words).toBe(10);
    expect(check.clean).toBe(0);
    // Case and diacritics do not hide a match: the whole Czech line is echoed.
    expect(check.unicode).toBe(12);
    expect(check.tinySource).toBe(0);
    expect(check.noMeta).toBe(0);
  });
});
