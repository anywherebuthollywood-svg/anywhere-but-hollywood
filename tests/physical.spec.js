const { test, expect } = require('@playwright/test');
const { waitForMail } = require('./support/mail');
const { execFileSync } = require('node:child_process');
const { PASSWORD, dismissAdminEmailConfirm, signIn: signInAs } = require('./support/nav');

const ADMIN = 'abhplayadmin';

function wp(action, file = 'physical.php') {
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

function onWpAdminDashboard(href) {
  try {
    const path = new URL(href).pathname.replace(/\/+$/, '');
    return path === '/wp-admin' || path === '/wp-admin/index.php';
  } catch (err) {
    return false;
  }
}

async function signIn(page) {
  const admin = wp('ensure', 'admin.php');
  if (admin.error) {
    throw new Error(admin.error);
  }
  await signInAs(page, ADMIN, PASSWORD, { clearCookies: true });
  await dismissAdminEmailConfirm(page);
  await page.waitForLoadState('domcontentloaded');
}

async function openWpAdmin(page, path = '/wp-admin/') {
  await signIn(page);
  const wantDashboard = path === '/wp-admin/' || path === '/wp-admin';
  if (wantDashboard && onWpAdminDashboard(page.url())) {
    return;
  }
  await page.goto(path, { waitUntil: 'domcontentloaded' });
}

test.describe('physical media refresh', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(60_000);

  test.beforeAll(() => {
    const admin = wp('ensure', 'admin.php');
    if (admin.error) {
      throw new Error(admin.error);
    }
    wp('snapshot');
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  test('is scheduled, skips removed catalog hits, and prunes filled movies', () => {
    const check = wp('guards');
    expect(check.enabled).toBe(true);
    expect(check.scheduled).toBe(true);
    expect(check.count).toBeGreaterThan(0);
    expect(check.all_imdb).toBe(true);
    expect(check.rejects_catalog).toBe(true);
    expect(check.with).toBeGreaterThan(0);
    expect(check.without).toBeGreaterThan(0);
    expect(check.pruned_kept_empty).toBe(true);
    expect(check.pruned_dropped_listed).toBe(true);
  });

  test('daily cron does not spend lookup quota off Live', () => {
    const check = wp('cron-local');
    expect(check.env).toBe('local');
    expect(check.queue_same).toBe(true);
    expect(check.stamps_same).toBe(true);
    expect(check.due).toBeGreaterThan(0);
  });

  test('refresh leaves member and staff-edited editions alone', () => {
    const check = wp('owned');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.member_id).toBeGreaterThan(0);
    expect(check.skip_member).toBe(true);
    expect(check.skip_staff).toBe(true);
  });

  test('empty listing digest is emailed to the site admin', async () => {
    const sent = wp('mail');
    if (sent.error) {
      throw new Error(sent.error);
    }
    expect(sent.sent).toBe(true);
    // Body assertions still need the catcher, whose delivery is batched locally.
    const digest = await waitForMail(
      (body) => body.includes('UPCMDB did not find') && (body.includes(sent.label) || body.includes(`post=${sent.id}`)),
      { attempts: 30, delayMs: 1000 }
    );
    expect(digest).toBe(true);
  });

  test('an admin can dismiss an empty listing notice', async ({ page }) => {
    const notice = wp('setup-notice');
    if (notice.error) {
      throw new Error(notice.error);
    }
    await openWpAdmin(page);
    const box = page.locator('.notice.notice-warning', { hasText: 'UPCMDB found no disc editions' });
    await expect(box).toBeVisible();
    await expect(box).toContainText(notice.label);
    await expect(box).toContainText('Daily lookup does not ask Claude');
    await box.getByRole('link', { name: 'Dismiss', exact: true }).click();
    await expect(page.locator('.notice.notice-warning', { hasText: notice.label })).toHaveCount(0);
  });

  test('writeup draft settings list films without discs', async ({ page }) => {
    const list = wp('empty-listing');
    expect(list.total).toBeGreaterThan(0);
    expect(list.open_capped).toBe(true);
    expect(list.open_empty).toBe(true);
    expect(list.open_unscanned).toBe(true);
    expect(list.more_empty).toBe(true);
    expect(list.open_count + list.more_count).toBe(list.total);

    await openWpAdmin(page, '/wp-admin/options-general.php?page=abh-claude');
    await expect(page.getByText('Physical listing refresh')).toBeVisible();
    await expect(page.getByLabel('Once a day, look up new disc editions from UPCMDB')).toBeChecked();
    await expect(page.getByText('you get an admin notice and email')).toBeVisible();
    const box = page.locator('.abh-physical-empty-list');
    await expect(box.getByText(list.total_label, { exact: true })).toBeVisible();
    if (list.open_first) {
      await expect(box.locator('.abh-physical-empty-open').getByRole('link', { name: list.open_first, exact: true })).toBeVisible();
    }
    if (list.more_count > 0) {
      await expect(box.getByText(list.more_summary, { exact: true })).toBeVisible();
      const hidden = box.locator('.abh-physical-empty-more').getByRole('link', { name: list.more_first, exact: true });
      await expect(hidden).toBeHidden();
      await box.locator('.abh-physical-empty-more summary').click();
      await expect(hidden).toBeVisible();
    }
  });

  test('catalog page creation never asks UPCitemdb, but the staff button still can', async ({ page }) => {
    const guard = wp('upcitemdb-guard');
    expect(guard.ready).toBe(true);
    // The seed ran UPCMDB and stopped: not one api.upcitemdb.com request.
    expect(guard.create_upcmdb).toBeGreaterThan(0);
    expect(guard.create_calls).toBe(0);
    expect(guard.create_rows).toBe(0);
    // Search Physical Media keeps its on-demand lookup.
    expect(guard.on_demand_calls).toBeGreaterThan(0);
    expect(guard.kept_count).toBe(1);
    expect(guard.kept_row).toBe(true);

    // The switch is gone rather than merely off: no option, no helper.
    const state = wp('upcitemdb-state');
    expect(state.switch_gone).toBe(true);
    expect(state.switch_helper).toBe(false);
    expect(state.ready).toBe(true);

    await openWpAdmin(page, '/wp-admin/options-general.php?page=abh-claude');
    await expect(
      page.getByLabel('Ask UPCitemdb when UPCMDB finds fewer than three editions')
    ).toHaveCount(0);
    // The databases list names every saved provider, one row each, and every
    // row carries the fields that provider needs. Saving is not part of this
    // test, so it starts from whatever order is on the page.
    const rows = page.locator('#abh_catalog_rows .abh-catalog-row');
    const before = await rows.count();
    expect(before).toBeGreaterThan(0);
    await expect(page.getByText('Saved databases:')).toBeVisible();
    await expect(rows.first().locator('.abh-catalog-slot')).toHaveText('Primary');
    await expect(rows.first().locator('.abh-catalog-name')).not.toBeEmpty();

    // The databases on offer are the three a search can ask, one hidden template
    // each for the add button. A row that no search could ask is not something
    // the page offers any more.
    const registry = await page
      .locator('template.abh-catalog-template')
      .evaluateAll((els) => els.map((el) => el.getAttribute('data-provider')));
    expect(registry).toEqual(['upcmdb', 'upcitemdb', 'ebay']);

    // A database already on a row is never offered again: a second row of it
    // would read the first row's key and spend a second request on the same
    // answer.
    const used = await rows.evaluateAll((els) => els.map((el) => el.getAttribute('data-provider')));
    const offered = await page
      .locator('#abh_catalog_new option')
      .evaluateAll((els) => els.map((el) => el.value));
    for (const slug of used) {
      expect(offered).not.toContain(slug);
    }

    // A row holds the database it was added for, as a value rather than as a
    // choice, so a saved key can only ever be read against the database that
    // issued it. Which database is primary is the order of the rows, which is
    // what the moves are for.
    const primary = rows.first();
    const was = await primary.getAttribute('data-provider');
    expect(['upcmdb', 'upcitemdb', 'ebay']).toContain(was);
    await expect(primary.locator('select.abh-catalog-provider')).toHaveCount(0);
    await expect(primary.locator('input[name$="[provider]"]')).toHaveValue(was);
    await expect(primary.locator('.abh-catalog-name')).not.toBeEmpty();
    await expect(primary.locator('.abh-catalog-slot')).toHaveText('Primary');
    await expect(rows).toHaveCount(before);
  });

  test('a backup database can be switched off and keep its key', async ({ page }) => {
    const swap = wp('catalog-toggle');
    // The primary has no switch to post, so it stays on by position; the
    // unchecked backup is off and the ticked one is on.
    expect(swap.flags).toEqual([true, false, true]);
    expect(swap.primary_ready).toBe(true);
    // The switched-off backup kept its saved key, so the box is not a delete.
    expect(swap.kept_key).toBe(swap.off_key);
    expect(swap.off_kept_key).toBe(swap.off_key);
    expect(swap.ready_off).toBe(true);
    expect(swap.usable_off).toBe(false);
    // A switched-off backup is never asked, while the backup left on still is.
    expect(swap.one_hits.upcitemdb).toBe(0);
    expect(swap.one_hits.upcmdb).toBe(0);
    expect(swap.one_hits.ebay).toBeGreaterThan(0);
    // The copy names the switch rather than promising the search.
    expect(swap.naming).toEqual(['Primary: UPCMDB', 'Backup 1: UPCitemdb (off)', 'Backup 2: eBay']);
    expect(swap.backup_ready).toBe(true);
    expect(swap.backup_help).toContain('Switched off: UPCitemdb');
    // Every backup off leaves the button with nothing to run.
    expect(swap.off_naming).toEqual(['Primary: UPCMDB', 'Backup 1: UPCitemdb (off)', 'Backup 2: eBay (off)']);
    expect(swap.off_ready).toBe(false);
    expect(swap.off_help).toBe('Switched off: UPCitemdb, eBay.');
    expect(swap.off_hits).toEqual({ upcmdb: 0, upcitemdb: 0, ebay: 0, other: 0 });
    // The list this ran against was handed back, so the page is untouched.
    expect(swap.restored).toBe(true);

    await openWpAdmin(page, '/wp-admin/options-general.php?page=abh-claude');
    const rows = page.locator('#abh_catalog_rows .abh-catalog-row');
    const primary = rows.first();
    await expect(primary.locator('.abh-catalog-slot')).toHaveText('Primary');
    // The primary is always asked, so its switch is hidden and already on.
    await expect(primary.getByLabel('Run on Manual Search')).toBeHidden();
    await expect(primary.getByLabel('Run on Manual Search')).toBeChecked();

    // A new backup arrives switched on, and the box posts under the row. Every
    // database is already on a row and the picker never offers one twice, so the
    // row to add has to be freed first: removing a row puts its database back on
    // the picker.
    const before = await rows.count();
    const freed = await rows.last().getAttribute('data-provider');
    await rows.last().getByRole('button', { name: 'Remove', exact: true }).click();
    await expect(rows).toHaveCount(before - 1);
    const offered = await page
      .locator('#abh_catalog_new option')
      .evaluateAll((els) => els.map((el) => el.value));
    expect(offered).toContain(freed);
    await page.locator('#abh_catalog_new').selectOption(freed);
    await page.locator('#abh_catalog_add').click();
    await expect(rows).toHaveCount(before);
    const added = rows.last();
    await expect(added).toHaveAttribute('data-provider', freed);
    const id = await added.getAttribute('data-id');
    // A row by identity, so a move does not leave the locator pointing at
    // whichever row happens to be last now.
    const mine = page.locator(`#abh_catalog_rows .abh-catalog-row[data-id="${id}"]`);
    const box = mine.getByLabel('Run on Manual Search');
    await expect(box).toBeVisible();
    await expect(box).toBeChecked();
    await expect(box).toHaveAttribute('name', /\[enabled\]$/);

    // Unchecking keeps the fields and marks the row off.
    await box.uncheck();
    await expect(box).not.toBeChecked();
    await expect(mine).toHaveClass(/is-off/);

    // Moving it above the primary swaps the roles: the top row is always asked,
    // so its hidden switch comes back ticked and the row is no longer off. The
    // tick it carried as a backup is not lost on the way up.
    await mine.getByRole('button', { name: 'Move up', exact: true }).click();
    await expect(mine.locator('.abh-catalog-slot')).toHaveText('Backup 1');
    await expect(box).toBeVisible();
    await expect(box).not.toBeChecked();
    await mine.getByRole('button', { name: 'Move up', exact: true }).click();
    await expect(mine.locator('.abh-catalog-slot')).toHaveText('Primary');
    await expect(box).toBeHidden();
    await expect(box).toBeChecked();
    await expect(mine).not.toHaveClass(/is-off/);

    // The database it displaced is a backup now, with a switch of its own.
    const top = rows.first();
    await expect(top).toHaveAttribute('data-id', id);
    const second = rows.nth(1);
    await expect(second.locator('.abh-catalog-slot')).toHaveText('Backup 1');
    await expect(second.getByLabel('Run on Manual Search')).toBeVisible();
    await expect(second.getByLabel('Run on Manual Search')).toBeChecked();

    await rows.nth(1).getByRole('button', { name: 'Remove', exact: true }).click();
    await expect(rows).toHaveCount(before - 1);
  });

  test('a row keeps its own saved key when the order changes', async ({ page }) => {
    const order = wp('catalog-order');
    // The three databases saved, in the order they were saved in.
    expect(order.before).toEqual(['UPCMDB', 'UPCitemdb', 'eBay']);
    // eBay is moved to the top: the same three rows, in the order they were
    // posted, and the copy names the new primary.
    expect(order.order).toEqual(['o3:eBay', 'o1:UPCMDB', 'o2:UPCitemdb']);
    expect(order.named).toEqual(['Primary: eBay', 'Backup 1: UPCMDB', 'Backup 2: UPCitemdb']);
    // Every credential was posted blank, the way the page posts a key that is
    // already on file. Each row came back holding its own value: the row that
    // moved took its fields with it, and the rows it passed kept theirs.
    expect(order.keys).toEqual({
      o1: order.upcmdb_key,
      o2: order.upcitemdb_key,
      o3: order.ebay_fields,
    });
    // A reorder is not a switch: the two backups are still asked.
    expect(order.flags).toEqual([true, true, true]);
    // A row posted as a different database does not inherit a field of the same
    // name from the database it used to be, even though both are called "key".
    expect(order.swapped_key).toBe('');
    // The page draws one row per saved database, and the database on a row is a
    // value rather than a choice. Other database is gone from the list.
    expect(order.rows).toBe(3);
    expect(order.templates).toBe(3);
    expect(order.providers).toEqual(['upcmdb', 'upcitemdb', 'ebay']);
    expect(order.row_select).toBe(false);
    expect(order.other_database).toBe(false);
    // The list this ran against was handed back, so the page is untouched.
    expect(order.restored).toBe(true);

    await openWpAdmin(page, '/wp-admin/options-general.php?page=abh-claude');
    const rows = page.locator('#abh_catalog_rows .abh-catalog-row');
    // The list holds the primary and its two backups, so every database is on a
    // row and there is nothing to add: the picker and its button are gone.
    const before = await rows.count();
    expect(before).toBe(3);
    await expect(page.locator('.abh-catalog-add')).toBeHidden();
    // No row offers a database to choose: the value it posts is the one it was
    // saved with, so its key can only be read against the database that issued
    // it. Moving rows is the way to change which one is primary.
    await expect(page.locator('#abh_catalog_rows select.abh-catalog-provider')).toHaveCount(0);

    // A pasted key stays in the row it was typed into when that row moves up, and
    // so does every value in the row it passes: the fields travel with the row
    // rather than being rebuilt for the slot it lands in, which is what makes the
    // moves safe to use for changing the priority.
    const backup = rows.nth(1);
    const backupId = await backup.getAttribute('data-id');
    const database = await backup.getAttribute('data-provider');
    const mine = page.locator(`#abh_catalog_rows .abh-catalog-row[data-id="${backupId}"]`);
    const mineKey = mine.locator('.abh-catalog-fields input').first();
    await mineKey.fill('PLAYWRIGHTPASTEDKEY000000000000001');
    const ahead = rows.nth(0);
    const aheadId = await ahead.getAttribute('data-id');
    const aheadDb = await ahead.getAttribute('data-provider');
    const aheadValue = await ahead.locator('.abh-catalog-fields input').first().inputValue();

    await mine.getByRole('button', { name: 'Move up', exact: true }).click();

    // It is the primary now, still on the database it was added for, holding the
    // key that was pasted into it. The primary is always asked, so its switch is
    // hidden and on.
    await expect(mine.locator('.abh-catalog-slot')).toHaveText('Primary');
    await expect(mine).toHaveAttribute('data-provider', database);
    await expect(mine.locator('input[name$="[provider]"]')).toHaveValue(database);
    await expect(mineKey).toHaveValue('PLAYWRIGHTPASTEDKEY000000000000001');
    await expect(mine.getByLabel('Run on Manual Search')).toBeHidden();
    await expect(mine.getByLabel('Run on Manual Search')).toBeChecked();
    // The database it passed is a backup, still on its own database, and its own
    // value is untouched: nothing was exchanged between the two rows.
    const passed = page.locator(`#abh_catalog_rows .abh-catalog-row[data-id="${aheadId}"]`);
    await expect(passed.locator('.abh-catalog-slot')).toHaveText('Backup 1');
    await expect(passed).toHaveAttribute('data-provider', aheadDb);
    await expect(passed.locator('.abh-catalog-fields input').first()).toHaveValue(aheadValue);
    await expect(passed.getByLabel('Run on Manual Search')).toBeVisible();
  });

  test('the list holds a primary and two backups and no more', () => {
    const cap = wp('catalog-cap');
    expect(cap.max).toBe(3);
    // A page that posts a fourth database saves three: the extra row is dropped
    // rather than stored for a page that would never render it, and a row naming
    // a database the registry does not know is dropped without taking a slot.
    expect(cap.post_names).toEqual(['UPCMDB', 'UPCitemdb', 'eBay']);
    // A list written straight to the option with four rows reads as three, and
    // the three it keeps are the first three, in order.
    expect(cap.read_names).toEqual(['eBay', 'UPCMDB', 'UPCitemdb']);
    expect(cap.read_count).toBe(3);
    expect(cap.rows_shown).toBe(3);
    expect(cap.page_max).toBe(true);
    // At the cap the way to add is gone, and a line says what frees a slot.
    expect(cap.add_hidden).toBe(true);
    expect(cap.limit_shown).toBe(true);
    // Under the cap, the picker and the button are back.
    expect(cap.rows_room).toBe(2);
    expect(cap.add_visible).toBe(true);
    expect(cap.limit_hidden).toBe(true);
    expect(cap.restored).toBe(true);
  });

  test('a film created with two or fewer disc editions tells the admin', () => {
    const thin = wp('thin-alert');
    // Three rows is not thin, and UPCMDB really answered — otherwise "no alert"
    // would pass merely because the seed did nothing.
    expect(thin.three_calls).toBeGreaterThan(0);
    expect(thin.three_queued).toBe(false);
    expect(thin.three_mails).toBe(0);
    // Two rows is the boundary and still counts as thin.
    expect(thin.two_count).toBe(2);
    expect(thin.two_mails).toBe(1);
    // No rows at all is thin, reads as "no disc editions", and mails once.
    expect(thin.zero_count).toBe(0);
    expect(thin.zero_mails).toBe(1);
    expect(thin.zero_to).toBe(thin.admin_email);
    expect(thin.zero_subject).toBe(true);
    expect(thin.zero_body).toBe(true);
    expect(thin.label_zero).toBe('no disc editions');
    expect(thin.label_one).toBe('1 disc edition');
    expect(thin.label_two).toBe('2 disc editions');
    expect(thin.label_three).toBe('3 disc editions');
    // One film is queued and mailed once, then dismissed or pruned.
    expect(thin.dedupe_queued).toBe(false);
    expect(thin.dedupe_mailed).toBe(false);
    expect(thin.dedupe_mails).toBe(0);
    expect(thin.dedupe_count).toBe(2);
    expect(thin.removed).toBe(true);
    expect(thin.others_kept).toBe(true);
    expect(thin.pruned).toBe(true);
    expect(thin.cleared).toBe(true);
  });

  test('the movie editor and Compose each offer the three searches', async ({ page }) => {
    const pick = wp('guards');
    const id = pick.with || pick.without;
    expect(id).toBeGreaterThan(0);

    // The classic movie editor (abh_page=1; the plain edit URL redirects to
    // Compose for anyone who can write one): three separate buttons, each
    // naming what it asks.
    await openWpAdmin(page, `/wp-admin/post.php?post=${id}&action=edit&abh_page=1`);
    for (const source of ['primary', 'backup', 'claude']) {
      const btn = page.locator(`#abh_editorial_physical_${source}`);
      await expect(btn).toBeVisible();
      await expect(btn).toHaveAttribute('data-source', source);
      await expect(btn).not.toBeEmpty();
    }
    await expect(page.locator('#abh_editorial_physical_status')).toContainText('Primary:');

    // Compose: the same three, from the same registry.
    await openWpAdmin(page, `/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=${id}`);
    for (const source of ['primary', 'backup', 'claude']) {
      const btn = page.locator(`#abh_claude_physical_${source}`);
      await expect(btn).toBeVisible();
      await expect(btn).toHaveAttribute('data-source', source);
      await expect(btn).not.toBeEmpty();
    }
    await expect(page.locator('#abh_physical_status')).toContainText('Primary:');
  });

  test('an admin can dismiss a thin catalog notice', async ({ page }) => {
    const notice = wp('thin-notice');
    if (notice.error) {
      throw new Error(notice.error);
    }
    await openWpAdmin(page);
    const box = page.locator('.notice.notice-warning', { hasText: 'two or fewer disc editions' });
    await expect(box).toBeVisible();
    await expect(box).toContainText(notice.label);
    await expect(box).toContainText('no disc editions');
    await expect(box.getByRole('link', { name: 'Dismiss all', exact: true })).toBeVisible();
    await box.getByRole('link', { name: 'Dismiss', exact: true }).click();
    await expect(page.locator('.notice.notice-warning', { hasText: notice.label })).toHaveCount(0);
  });

  test('a completed manual search ranks the film as already scanned', () => {
    const check = wp('manual-scan');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.empty_noted).toBe(true);
    expect(check.empty_stamped).toBe(true);
    expect(check.empty_in_open).toBe(false);
    expect(check.empty_in_more).toBe(true);
    expect(check.found_noted).toBe(true);
    expect(check.found_stamped).toBe(true);
    expect(check.found_in_open).toBe(false);
    expect(check.found_in_more).toBe(true);
    expect(check.last_run_untouched).toBe(true);
  });

  test('a failed catalog lookup does not rank as scanned', () => {
    const check = wp('manual-scan');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.quota_ignored).toBe(true);
    expect(check.upc_quota_ignored).toBe(true);
    expect(check.auth_ignored).toBe(true);
    expect(check.http_ignored).toBe(true);
    expect(check.failed_unstamped).toBe(true);
  });

  test('a search without a movie post does not stamp a scan', () => {
    const check = wp('manual-scan');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.no_movie).toBe(true);
  });

  test('writeup draft settings list the last scan hits and misses', async ({ page }) => {
    const last = wp('last-run-setup');
    if (last.error) {
      throw new Error(last.error);
    }
    expect(last.grouped_hit).toBe(true);
    expect(last.grouped_miss).toBe(true);
    expect(last.grouped_kept).toBe(true);

    await openWpAdmin(page, '/wp-admin/options-general.php?page=abh-claude');
    const box = page.locator('.abh-physical-last-run');
    await expect(box).toContainText('Last run');
    await expect(box.getByText('1 film got new disc editions:')).toBeVisible();
    await expect(box.locator('.abh-physical-last-hits').getByRole('link', { name: last.hit_label, exact: true })).toBeVisible();
    await expect(box.getByText('1 film still has no discs:')).toBeVisible();
    await expect(box.locator('.abh-physical-last-misses').getByRole('link', { name: last.miss_label, exact: true })).toBeVisible();
    if (last.kept) {
      await expect(box.getByText('1 already listed, no new editions')).toBeVisible();
      const hidden = box.locator('.abh-physical-last-kept').getByRole('link', { name: last.kept_label, exact: true });
      await expect(hidden).toBeHidden();
      await box.locator('.abh-physical-last-kept summary').click();
      await expect(hidden).toBeVisible();
    }
  });

  test('search quota raises an admin notice and email without a live lookup', async ({ page }) => {
    const quota = wp('quota-setup');
    expect(quota.ignored).toBe(true);
    expect(quota.mailed).toBe(true);
    expect(quota.same_alert).toBe(true);
    expect(quota.stored).toBe(true);
    expect(quota.source).toBe('UPCMDB');
    expect(quota.message).toContain('monthly request limit');

    const alert = await waitForMail(
      (body) => body.includes('daily physical media lookup stopped') && body.includes(quota.message),
      { attempts: 30, delayMs: 1000 }
    );
    expect(alert).toBe(true);

    await openWpAdmin(page);
    const box = page.locator('.notice.notice-error', { hasText: 'monthly request limit' });
    await expect(box).toBeVisible();
    await expect(box).toContainText('daily physical media lookup stopped');
    await box.getByRole('link', { name: 'Dismiss' }).click();
    await expect(page.locator('.notice.notice-error', { hasText: 'monthly request limit' })).toHaveCount(0);
    expect(wp('quota-check').cleared).toBe(true);
  });
});
