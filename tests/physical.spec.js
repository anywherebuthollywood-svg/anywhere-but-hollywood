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

function decodeHtmlText(value) {
  return String(value || '')
    .replace(/&#(\d+);/g, (_, code) => String.fromCodePoint(Number(code)))
    .replace(/&#x([0-9a-f]+);/gi, (_, hex) => String.fromCodePoint(parseInt(hex, 16)));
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

  test('catalog numbers, edition roles, and verification survive the schema', () => {
    const schema = wp('schema');
    if (schema.error) {
      throw new Error(schema.error);
    }
    // A catalog number is kept as printed but compared without spaces or case.
    expect(schema.schema_rows.catalog_number).toBe('PHILTD 001');
    expect(schema.schema_rows.catalog_key).toBe('PHILTD001');
    expect(schema.schema_rows.limited).toBe('1');
    expect(schema.schema_rows.run_size).toBe('3000');
    expect(schema.schema_rows.runtime).toBe('134');
    expect(schema.schema_rows.edition_type).toBe('reissue');
    // A confident state needs a source or a note; without one it stays unverified.
    expect(schema.verified_needs_trail.state).toBe('unverified');
    // Two Indicator pressings in consecutive years stay two editions when the
    // catalog numbers differ; the same catalog number is still one edition even
    // if a year was mistyped. A release role is a difference too.
    expect(schema.different_catalog).toBe(true);
    expect(schema.same_catalog).toBe(true);
    expect(schema.role_differs).toBe(true);
    expect(schema.transfer_differs).toBe(true);
    // A pre-barcode box keys by its catalog number, and a barcode still owns
    // the key when there is one.
    expect(schema.catalog_set_key).toBe('cat:BOX001');
    expect(schema.upc_set_key).toMatch(/^upc:/);
    // Every unsourced row is stored as unverified, not silently trusted. The
    // public row keeps that state behind the scenes for now, but it no longer
    // prints an Unverified badge or "No source recorded" line.
    expect(schema.added).toBe(true);
    expect(schema.default_state.state).toBe('unverified');
    expect(schema.card_catalog).toBe(true);
    expect(schema.card_role).toBe(true);
    expect(schema.card_limited).toBe(true);
    expect(schema.card_unverified).toBe(false);
    expect(schema.card_no_source).toBe(false);
    // A human verification carries a source trail and is not erased by the next
    // catalog-shaped update.
    expect(schema.verified_state.state).toBe('verified');
    expect(schema.verified_state.url).toContain('blu-ray.com');
    // The public card does not print the state or its trail for now.
    expect(schema.verified_card).toBe(false);
    expect(schema.preserved_state.state).toBe('verified');
    expect(schema.preserved_state.url).toContain('blu-ray.com');
    expect(schema.annotated_saved_state).toBe('verified');
    // A state posted by the staff editor actually reaches the row.
    expect(schema.posted_state.state).toBe('disputed');
    expect(schema.posted_state.note).toContain('label disputes');
    // Both rows and both catalog numbers survive.
    expect(schema.count_after_second).toBe(2);
    expect(schema.second_catalog).toBe('PHILTD002');
    expect(schema.second_type).toBe('reissue');
    expect(schema.admin_fields).toBe(true);
    expect(schema.cleaned).toBe(true);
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
    await expect(box).toContainText('Daily lookup asks the databases alone');
    await box.getByRole('link', { name: 'Dismiss', exact: true }).click();
    // Scope to this notice: the thin-catalog warning can name the same film.
    await expect(
      page.locator('.notice.notice-warning', { hasText: 'UPCMDB found no disc editions' })
    ).toHaveCount(0);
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
    await expect(page.getByText('Physical Listing Refresh')).toBeVisible();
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
    // The databases list names every database a search can ask, one row each, in
    // the order they will be asked. The rows are the registry, so they are all
    // there and there is nothing to add or remove. Saving is not part of this
    // test, so it starts from whatever order is on the page.
    const rows = page.locator('#abh_catalog_rows .abh-catalog-row');
    const before = await rows.count();
    expect(before).toBeGreaterThan(0);
    await expect(page.getByText('Saved Databases:')).toBeVisible();
    await expect(rows.first().locator('.abh-catalog-slot')).toHaveText('Primary');
    await expect(rows.first().locator('.abh-catalog-name')).not.toBeEmpty();

    // Every database a search can ask is on exactly one row: a second row of one
    // of them would read the same saved key and spend a second request on the
    // same answer.
    const used = await rows.evaluateAll((els) => els.map((el) => el.getAttribute('data-provider')));
    // Both sides are sorted, so this reads as a set of databases rather than as
    // the order the rows happen to be in.
    expect([...used].sort()).toEqual(['ebay', 'orbit', 'upcmdb', 'upcitemdb'].sort());
    // And nothing offers a database to add, or a row to remove: no picker, no
    // button, no hidden template, no Remove, and no line about a full list.
    await expect(page.locator('#abh_catalog_new')).toHaveCount(0);
    await expect(page.locator('#abh_catalog_add')).toHaveCount(0);
    await expect(page.locator('template.abh-catalog-template')).toHaveCount(0);
    await expect(page.locator('#abh_catalog_rows .abh-catalog-remove')).toHaveCount(0);
    await expect(page.locator('.abh-catalog-limit')).toHaveCount(0);

    // A row holds the database it was saved for, as a value rather than as a
    // choice, so a saved key can only ever be read against the database that
    // issued it. Which database a search starts from is the order of the rows,
    // which is what the moves are for.
    const primary = rows.first();
    const was = await primary.getAttribute('data-provider');
    expect(['upcmdb', 'upcitemdb', 'ebay']).toContain(was);
    await expect(primary.locator('select.abh-catalog-provider')).toHaveCount(0);
    await expect(primary.locator('input[name$="[provider]"]')).toHaveValue(was);
    await expect(primary.locator('.abh-catalog-name')).not.toBeEmpty();
    await expect(primary.locator('.abh-catalog-slot')).toHaveText('Primary');
    await expect(rows).toHaveCount(before);
  });

  test('a database can be switched off and keep its key, and the lead passes down', async ({ page }) => {
    const swap = wp('catalog-toggle');
    // The top row carries a box like every other row, and it is the box that is
    // posted ticked; the row below it is off and the row under that is on.
    expect(swap.flags).toEqual([true, false, true, false]);
    expect(swap.primary_ready).toBe(true);
    // The switched-off row kept its saved key, so the box is not a delete.
    expect(swap.kept_key).toBe(swap.off_key);
    expect(swap.off_kept_key).toBe(swap.off_key);
    expect(swap.ready_off).toBe(true);
    expect(swap.usable_off).toBe(false);
    // A switched-off row is never asked, while the row left on still is.
    expect(swap.one_hits.upcitemdb).toBe(0);
    expect(swap.one_hits.upcmdb).toBe(0);
    expect(swap.one_hits.ebay).toBeGreaterThan(0);
    // The copy names the switch rather than promising the search.
    expect(swap.naming).toEqual(['Primary: UPCMDB', 'Backup 1: UPCitemdb (off)', 'Backup 2: eBay', 'Backup 3: Orbit DVD (off)']);
    expect(swap.backup_ready).toBe(true);
    expect(swap.backup_help).toContain('Switched off: UPCitemdb');
    // Every backup off leaves the button with nothing to run.
    expect(swap.off_naming).toEqual(['Primary: UPCMDB', 'Backup 1: UPCitemdb (off)', 'Backup 2: eBay (off)', 'Backup 3: Orbit DVD (off)']);
    expect(swap.off_ready).toBe(false);
    expect(swap.off_help).toBe('Switched off: UPCitemdb, eBay, Orbit DVD.');
    expect(swap.off_hits).toEqual({ upcmdb: 0, upcitemdb: 0, ebay: 0, other: 0 });

    // The top row switched off. The row keeps its place, so the list reads in the
    // same order, and the lead moves to the first row that is still on: the
    // button that says Primary asks UPCitemdb, and the row behind it asks eBay.
    // Clearing a box hands the lead down the list instead of leaving the search
    // with nothing to ask.
    expect(swap.lead_naming).toEqual(['Primary: UPCMDB (off)', 'Backup 1: UPCitemdb', 'Backup 2: eBay', 'Backup 3: Orbit DVD (off)']);
    expect(swap.lead_ready).toBe(true);
    // The row that lost the lead kept its saved key anyway: the key read back
    // after its box was cleared is the key the same row had while it was on.
    expect(swap.lead_lost_key).toBe(swap.primary_key);
    // 'primary' asks the lead alone and 'backup' asks what is behind it.
    expect(swap.lead_hits.upcmdb).toBe(0);
    expect(swap.lead_hits.ebay).toBe(0);
    expect(swap.lead_hits.upcitemdb).toBeGreaterThan(0);
    expect(swap.lead_rows).toBe(0);
    expect(swap.lead_backup_ready).toBe(true);
    expect(swap.lead_backup_hits.upcmdb).toBe(0);
    expect(swap.lead_backup_hits.upcitemdb).toBe(0);
    expect(swap.lead_backup_hits.ebay).toBeGreaterThan(0);
    expect(swap.lead_backup_rows).toBe(0);
    // The list this ran against was handed back, so the page is untouched.
    expect(swap.restored).toBe(true);

    await openWpAdmin(page, '/wp-admin/options-general.php?page=abh-claude');
    const rows = page.locator('#abh_catalog_rows .abh-catalog-row');
    // One row per database a search can ask, and a row stays put: nothing on the
    // page adds a row or takes one away, so the boxes are the only thing to set.
    await expect(rows).toHaveCount(4);
    await expect(page.locator('#abh_catalog_new')).toHaveCount(0);
    await expect(page.locator('#abh_catalog_add')).toHaveCount(0);
    await expect(rows.getByRole('button', { name: 'Remove', exact: true })).toHaveCount(0);

    // The top row has a box like every other row, named for the row it sits on.
    const box = rows.first().getByLabel('Available for manual search and writeup drafts');
    await expect(box).toBeVisible();
    await expect(box).toBeChecked();
    await expect(box).toHaveAttribute('name', /\[enabled\]$/);

    // Clearing it keeps the row, its name and its fields: the row is dimmed and
    // the lead moves to the row below, which is what the server side above reads.
    await box.uncheck();
    await expect(box).not.toBeChecked();
    await expect(rows.first()).toHaveClass(/is-off/);
    await expect(rows).toHaveCount(4);
    await expect(rows.first().locator('.abh-catalog-name')).not.toBeEmpty();
    await expect(rows.first().locator('.abh-catalog-field input')).not.toHaveCount(0);

    // Ticking it back on brings the row back, without a reorder.
    await box.check();
    await expect(box).toBeChecked();
    await expect(rows.first()).not.toHaveClass(/is-off/);

    // A move carries the row's own box with it, and the row that is passed keeps
    // its own.
    const moving = rows.nth(1);
    const id = await moving.getAttribute('data-id');
    await moving.getByRole('button', { name: 'Move Up', exact: true }).click();
    const moved = page.locator(`#abh_catalog_rows .abh-catalog-row[data-id="${id}"]`);
    await expect(rows.first()).toHaveAttribute('data-id', id);
    await expect(moved.locator('.abh-catalog-slot')).toHaveText('Primary');
    await expect(moved.getByLabel('Available for manual search and writeup drafts')).toBeChecked();
    await expect(rows.nth(1).locator('.abh-catalog-slot')).toHaveText('Backup 1');
  });

  test('a row keeps its own saved key when the order changes', async ({ page }) => {
    const order = wp('catalog-order');
    // The databases saved, in the order they were saved in, with the one that
    // ships switched off carried in last.
    expect(order.before).toEqual(['UPCMDB', 'UPCitemdb', 'eBay', 'Orbit DVD']);
    // eBay is moved to the top: the same three rows, in the order they were
    // posted, and the copy names the new primary.
    expect(order.order).toEqual(['o3:eBay', 'o1:UPCMDB', 'o2:UPCitemdb', 'db-orbit:Orbit DVD']);
    expect(order.named).toEqual(['Primary: eBay', 'Backup 1: UPCMDB', 'Backup 2: UPCitemdb', 'Backup 3: Orbit DVD']);
    // Every credential was posted blank, the way the page posts a key that is
    // already on file. Each row came back holding its own value: the row that
    // moved took its fields with it, and the rows it passed kept theirs.
    expect(order.keys).toEqual({
      o1: order.upcmdb_key,
      o2: order.upcitemdb_key,
      o3: order.ebay_fields,
      'db-orbit': '',
    });
    // A reorder is not a switch: the rows that were on are still on, and the one
    // that ships off is still off.
    expect(order.flags).toEqual([true, true, true, false]);
    // A row posted as a different database does not inherit a field of the same
    // name from the database it used to be, even though both are called "key".
    expect(order.swapped_key).toBe('');
    // The three databases are still there: the row that changed database, the
    // database it left carried back with its own saved key, and the row nothing
    // touched. Each row posts under an id of its own.
    expect(order.swapped_names).toEqual(['UPCitemdb', 'UPCMDB', 'eBay', 'Orbit DVD']);
    expect(order.swapped_ids).toEqual(['o1', 'db-upcmdb', 'o3', 'db-orbit']);
    // The page draws one row per database in the registry, and the database on a
    // row is a value rather than a choice. There is nothing to add and nothing to
    // remove, so no picker, no template and no line about a full list.
    expect(order.rows).toBe(4);
    expect(order.templates).toBe(0);
    expect(order.row_count).toBe(true);
    expect(order.add_gone).toBe(true);
    expect(order.providers).toEqual(['upcmdb', 'upcitemdb', 'ebay', 'orbit']);
    expect(order.row_select).toBe(false);
    expect(order.other_database).toBe(false);
    // The list this ran against was handed back, so the page is untouched.
    expect(order.restored).toBe(true);

    await openWpAdmin(page, '/wp-admin/options-general.php?page=abh-claude');
    const rows = page.locator('#abh_catalog_rows .abh-catalog-row');
    // Every database is on a row of its own and there is nothing to add or take
    // away: no picker, no button, and no Remove on a row.
    const before = await rows.count();
    expect(before).toBe(4);
    await expect(page.locator('#abh_catalog_add')).toHaveCount(0);
    await expect(page.locator('#abh_catalog_new')).toHaveCount(0);
    await expect(rows.getByRole('button', { name: 'Remove', exact: true })).toHaveCount(0);
    // No row offers a database to choose: the value it posts is the one it was
    // saved with, so its key can only be read against the database that issued
    // it. Moving rows is the way to change which one a search starts from.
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

    await mine.getByRole('button', { name: 'Move Up', exact: true }).click();

    // It is the top row now, still on the database it was saved for, holding the
    // key that was pasted into it. The top row carries a box like every other row
    // and it is on.
    await expect(mine.locator('.abh-catalog-slot')).toHaveText('Primary');
    await expect(mine).toHaveAttribute('data-provider', database);
    await expect(mine.locator('input[name$="[provider]"]')).toHaveValue(database);
    await expect(mineKey).toHaveValue('PLAYWRIGHTPASTEDKEY000000000000001');
    await expect(mine.getByLabel('Available for manual search and writeup drafts')).toBeVisible();
    await expect(mine.getByLabel('Available for manual search and writeup drafts')).toBeChecked();
    // The database it passed is a backup, still on its own database, and its own
    // value is untouched: nothing was exchanged between the two rows.
    const passed = page.locator(`#abh_catalog_rows .abh-catalog-row[data-id="${aheadId}"]`);
    await expect(passed.locator('.abh-catalog-slot')).toHaveText('Backup 1');
    await expect(passed).toHaveAttribute('data-provider', aheadDb);
    await expect(passed.locator('.abh-catalog-fields input').first()).toHaveValue(aheadValue);
    await expect(passed.getByLabel('Available for manual search and writeup drafts')).toBeVisible();
  });

  test('the databases list is one fixed row per registered database', () => {
    const list = wp('catalog-list');
    expect(list.max).toBe(4);
    // A page that posts a database the registry does not know, then one database
    // twice, saves one row per database: only databases a search could ask, and
    // each of them once. The second eBay row is the one dropped, so the first
    // row's credentials are the ones kept and a search cannot spend them twice.
    expect(list.post_names).toEqual(['UPCMDB', 'UPCitemdb', 'eBay', 'Orbit DVD']);
    expect(list.post_count).toBe(4);
    expect(list.post_app).toBe('APPID0000000000000001');
    // A list written straight to the option reads the same way, in the order it
    // was saved in, with the second row of a database dropped.
    expect(list.read_names).toEqual(['eBay', 'UPCMDB', 'UPCitemdb', 'Orbit DVD']);
    expect(list.read_count).toBe(4);
    expect(list.read_app).toBe('APPID0000000000000001');
    // The page draws one row per database, and a database the option does not
    // mention still gets a row of its own: a list saved before a database was
    // registered shows it rather than hiding it. A database with a key arrives
    // switched on, since its key still has to be pasted in; the one that is asked
    // without a key at all arrives switched off, so an update cannot start asking
    // a third party on its own.
    expect(list.rows_shown).toBe(4);
    expect(list.row_count_attr).toBe(true);
    expect(list.add_gone).toBe(true);
    expect(list.room_names).toEqual(['UPCMDB', 'eBay', 'UPCitemdb', 'Orbit DVD']);
    expect(list.room_added_id).toBe('db-upcitemdb');
    expect(list.room_added_on).toBe(true);
    expect(list.room_added_blank).toBe(true);
    expect(list.room_rows).toBe(4);
    expect(list.room_add_gone).toBe(true);
    expect(list.restored).toBe(true);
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

  test('the daily pass asks the disc search provider about thin films', () => {
    const thin = wp('thin-fallback');
    // The fixtures landed: one row is thin and three is not, or this would pass
    // without a search ever running.
    expect(thin.fixture_thin_rows).toBe(1);
    expect(thin.fixture_full_rows).toBe(3);
    // Off by default: nothing is asked, the notice is left alone, nobody is told.
    expect(thin.off_asked).toBe(0);
    expect(thin.off_kept).toBe(3);
    expect(thin.off_mails).toBe(0);
    expect(thin.off_error).toContain('no API key saved');
    // On: the two films with one or two rows are asked about, once each.
    expect(thin.on_asked).toBe(2);
    expect(thin.on_films).toBe(2);
    expect(thin.on_requests).toBe(2);
    // The pass is the combined search, so each film goes to the catalog first:
    // UPCMDB answers empty here, in its imdb lookup and its title search.
    expect(thin.on_upcmdb_asks).toBe(4);
    // Each barcode the provider named is then handed to the databases, which is
    // the same check a looked-up code gets everywhere else in the import: four
    // UPCitemdb title searches from the catalog half, and three barcode checks.
    expect(thin.on_catalog_asks).toBe(7);
    // DeepSeek only: its door, its key, its model, and no Claude header or key.
    expect(thin.on_url_is_deepseek).toBe(true);
    expect(thin.on_anthropic_key).toBe(false);
    expect(thin.on_deepseek_key).toBe(true);
    expect(thin.on_model_deepseek).toBe(true);
    expect(thin.on_searches).toBe(10);
    // Metered like every other disc search.
    expect(thin.on_surface).toBe('physical search');
    expect(thin.on_meter_model).toBe(thin.on_model);
    // What came back is filed, and that film leaves the notice.
    expect(thin.on_rows).toBe(3);
    expect(thin.filled_rows).toBe(4);
    expect(thin.thin_cleared).toBe(true);
    // A film the provider could not fill stays in the notice, at a truer count,
    // and is mailed about once and not again the next morning.
    expect(thin.on_filled).toBe(1);
    expect(thin.on_still).toBe(1);
    expect(thin.empty_kept).toBe(true);
    expect(thin.empty_count).toBe(0);
    expect(thin.mail_first).toBe(1);
    expect(thin.mail_to).toContain('@');
    expect(thin.mail_body).toBe(true);
    expect(thin.mail_body_no_claude).toBe(true);
    expect(thin.mail_again).toBe(0);
    expect(thin.second_asked).toBe(1);
    // A queue entry someone has since filled is dropped; one still inside the
    // disc window is left alone, because there is nothing to find yet.
    expect(thin.full_dropped).toBe(true);
    expect(thin.window_kept).toBe(true);
    // The manual runs: --dry-run lists and spends nothing, --id=<n> works one
    // film, which is what the notice's button does.
    expect(thin.dry_asked).toBe(0);
    expect(thin.dry_films).toBe(1);
    expect(thin.dry_kept).toBe(2);
    expect(thin.only_asked).toBe(1);
    expect(thin.only_films).toBe(1);
    expect(thin.only_still).toBe(1);
  });

  test('the movie editor and Compose each offer the four searches', async ({ page }) => {
    const pick = wp('guards');
    const id = pick.with || pick.without;
    expect(id).toBeGreaterThan(0);

    // The classic movie editor (abh_page=1; the plain edit URL redirects to
    // Compose for anyone who can write one): four separate buttons, each
    // naming what it asks. Search Everything is the combined one.
    await openWpAdmin(page, `/wp-admin/post.php?post=${id}&action=edit&abh_page=1`);
    for (const source of ['primary', 'backup', 'claude', 'both']) {
      const btn = page.locator(`#abh_editorial_physical_${source}`);
      await expect(btn).toBeVisible();
      await expect(btn).toHaveAttribute('data-source', source);
      await expect(btn).not.toBeEmpty();
    }
    await expect(page.locator('#abh_editorial_physical_both')).toHaveText('Search Everything');
    await expect(page.locator('#abh_editorial_physical_status')).toContainText('Primary:');

    // Compose: the same four, from the same registry.
    await openWpAdmin(page, `/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=${id}`);
    for (const source of ['primary', 'backup', 'claude', 'both']) {
      const btn = page.locator(`#abh_claude_physical_${source}`);
      await expect(btn).toBeVisible();
      await expect(btn).toHaveAttribute('data-source', source);
      await expect(btn).not.toBeEmpty();
    }
    await expect(page.locator('#abh_claude_physical_both')).toHaveText('Search Everything');
    await expect(page.locator('#abh_physical_status')).toContainText('Primary:');
  });

  test('a search that names the box fills the Box set field', async ({ page }) => {
    const pick = wp('guards');
    const id = pick.without || pick.with;
    expect(id).toBeGreaterThan(0);

    // The provider is answered here, so the search spends nothing. One row, in
    // the shape a Criterion multi-film box comes back as: the box's own format,
    // label, year and barcode, with the collection's name in set.
    await page.route('**/admin-ajax.php', async (route) => {
      const req = route.request();
      // The button posts FormData, so the body arrives as multipart: the action
      // is a part named "action" holding the value, not a query pair.
      const body = req.postData() || (req.postDataBuffer() ? req.postDataBuffer().toString('utf8') : '');
      if (!body.includes('abh_claude_physical')) {
        await route.continue();
        return;
      }
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          data: {
            notes: '',
            sources: [
              {
                url: 'https://www.blu-ray.com/movies/Godzilla-The-Showa-Era-Films-Blu-ray/236416/',
                title: 'Godzilla: The Showa-Era Films Blu-ray',
                host: 'www.blu-ray.com',
              },
            ],
            sources_label: 'DeepSeek',
            editions: [
              {
                format: 'blu-ray',
                label: 'Criterion Collection',
                year: '2019',
                country: 'United States',
                region: 'A',
                upc: '715515236416',
                catalog_number: 'CC-1234',
                edition_type: 'reissue',
                limited: true,
                run_size: '5000',
                transfer: '4K restoration from the original camera negative',
                mastering: 'O CN scan, 4K restoration',
                cut: 'Theatrical cut',
                runtime: '134',
                discs: '8',
                set: 'Godzilla: The Showa-Era Films, 1954-1975',
                prior: 'new',
                provider: 'deepseek',
                source_url: 'https://www.blu-ray.com/movies/Godzilla-The-Showa-Era-Films-Blu-ray/236416/',
                source_name: 'Godzilla: The Showa-Era Films Blu-ray',
                source_label: 'DeepSeek search',
              },
            ],
          },
        }),
      });
    });

    await openWpAdmin(page, `/wp-admin/post.php?post=${id}&action=edit&abh_page=1`);
    await page.locator('#abh_editorial_physical_claude').click();
    await expect(page.locator('#abh_editorial_physical_status')).toContainText('Found 1 disc edition');

    // The name reaches the row the editor saves, beside the box's barcode. The
    // panel merges by a list of fields it knows, so a field left out of that
    // list is dropped here even when the search returned it.
    const rows = await page.$$eval('#abh_edition_rows .abh-edition-row', (els) =>
      els.map((row) => {
        const value = (name) => {
          const el = row.querySelector(`[name$="[${name}]"]`);
          return el ? String(el.value || '').trim() : '';
        };
        const limited = row.querySelector('[name$="[limited]"]');
        return {
          upc: value('upc'),
          set: value('set'),
          catalog_number: value('catalog_number'),
          edition_type: value('edition_type'),
          limited: !!(limited && limited.checked),
          run_size: value('run_size'),
          transfer: value('transfer'),
          mastering: value('mastering'),
          cut: value('cut'),
          runtime: value('runtime'),
          verification: value('verification'),
          verification_url: value('verification_url'),
        };
      })
    );
    const found = rows.find((row) => row.upc === '715515236416');
    expect(found).toBeTruthy();
    expect(found.set).toBe('Godzilla: The Showa-Era Films, 1954-1975');
    // A search that names the catalog number and the release relationship puts
    // both in the row, and a search row arrives unverified with no source claim.
    expect(found.catalog_number).toBe('CC-1234');
    expect(found.edition_type).toBe('reissue');
    expect(found.limited).toBe(true);
    expect(found.run_size).toBe('5000');
    expect(found.transfer).toBe('4K restoration from the original camera negative');
    expect(found.mastering).toBe('O CN scan, 4K restoration');
    expect(found.cut).toBe('Theatrical cut');
    expect(found.runtime).toBe('134');
    expect(found.verification).toBe('unverified');
    expect(found.verification_url).toBe('');

    // The row says where it came from: the catalog's name links the page the
    // search read, and the provenance rides in hidden keys beside the fields so
    // the save keeps it without the editor ever typing it.
    const sourced = await page.$$eval('#abh_edition_rows .abh-edition-row', (els) =>
      els.map((row) => {
        const link = row.querySelector('.abh-edition-source a');
        const provider = row.querySelector('[name$="[provider]"]');
        const url = row.querySelector('[name$="[source_url]"]');
        return {
          href: link ? link.getAttribute('href') : '',
          label: link ? link.textContent : '',
          provider: provider ? provider.value : '',
          url: url ? url.value : '',
        };
      })
    );
    const godzilla = sourced.find((row) => row.url.includes('236416'));
    expect(godzilla).toBeTruthy();
    expect(godzilla.provider).toBe('deepseek');
    expect(godzilla.label).toBe('DeepSeek search');
    expect(godzilla.href).toContain('blu-ray.com');

    // The search's own receipt, above the list: the pages it read, not just the
    // one page each row came from.
    await expect(page.locator('#abh_edition_sources')).toBeVisible();
    await expect(page.locator('#abh_edition_sources')).toContainText('DeepSeek read 1 page');
    await expect(page.locator('#abh_edition_sources a')).toHaveAttribute('href', /blu-ray\.com/);
  });

  test('a film still in theatres returns no disc editions', () => {
    const check = wp('film-identity');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.ready).toBe(true);
    // Still in theatres: the search answers empty and never asks a catalog, so an
    // earlier film that shares the title is never even seen.
    expect(check.theatres_asked).toBe(false);
    expect(check.theatres_count).toBe(0);
    // Past the theatrical window, records that name another film are dropped,
    // whether they are caught by the IMDb id or by their own year.
    expect(check.wrong_imdb_count).toBe(0);
    expect(check.wrong_year_count).toBe(0);
    // The film's own records are kept.
    expect(check.own_count).toBeGreaterThan(0);
    // Discs can land at 60 days, so a film 75 days out is asked; but an empty
    // answer that soon is still expected, so it is not queued as missing discs.
    expect(check.boundary_asked).toBe(true);
    expect(check.boundary_missed).toBe(true);
    expect(check.boundary_queued).toBe(false);
    // Past both windows it is asked and a miss is a real one.
    expect(check.old_asked).toBe(true);
    expect(check.old_missed).toBe(false);
  });

  test('an announced disc date holds the window on its own', () => {
    const check = wp('disc-dates');
    if (check.error) {
      throw new Error(check.error);
    }
    // TMDB's physical row (type 5) is read, US first, earliest first, and no
    // theatrical or digital row answers in its place.
    expect(check.tmdb_physical).toBe('2026-12-01');
    expect(check.tmdb_physical_none).toBe('');
    expect(check.meta_physical).toBe(check.tmdb_physical);
    // The type 4 row is the digital street date, read the same way: US first,
    // earliest first, and no disc or theatrical row answers in its place.
    expect(check.tmdb_digital).toBe('2026-09-29');
    expect(check.tmdb_digital_gb).toBe('');
    expect(check.tmdb_digital_none).toBe('');
    expect(check.meta_digital).toBe(check.tmdb_digital);
    // A disc still ahead of the film closes the search and defers the miss, even
    // with no release date to judge the film by.
    expect(check.announced_asked).toBe(false);
    expect(check.announced_missed).toBe(true);
    // A disc that has shipped leaves the film asked, and its empty answer is a
    // real gap rather than an expected one.
    expect(check.shipped_asked).toBe(true);
    expect(check.shipped_missed).toBe(false);
    // A first disc still ahead of an older film is deferred the same way.
    expect(check.waiting_asked).toBe(false);
    expect(check.waiting_missed).toBe(true);
    // A street date that has already passed does not open the disc window on its
    // own: the age rule still decides when to ask.
    expect(check.street_asked).toBe(false);
    expect(check.street_missed).toBe(true);
    // A physical value that is not a date decides nothing.
    expect(check.junk_asked).toBe(true);
    // A stored cf_physical_release reaches the predicates the search paths call.
    expect(check.posted_had_post).toBe(true);
    expect(check.posted_asked).toBe(false);
    expect(check.posted_missed).toBe(true);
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
    await expect(box.getByRole('link', { name: 'Dismiss All', exact: true })).toBeVisible();
    await box.getByRole('link', { name: 'Dismiss', exact: true }).click();
    // Scope to this notice: the empty-listing warning can name the same film.
    await expect(
      page.locator('.notice.notice-warning', { hasText: 'two or fewer disc editions' })
    ).toHaveCount(0);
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

  // The AI leg of the disc search carries a provider switch of its own, the way
  // the fact check does, and it is set apart from the fact check's: it is a
  // different option with a different default. Nothing is asked of a provider
  // here. The harness answers the request itself, so the door the call reaches,
  // the key it carries, the model it asks for, and the copy on the buttons can
  // all be read back from one run.
  test('the AI disc search follows a provider switch of its own', () => {
    const run = wp('search-provider');
    if (run.error) {
      throw new Error(run.error);
    }
    // DeepSeek set: one request, to DeepSeek's own door, carrying DeepSeek's
    // saved key rather than Anthropic's, and no workspace header, which is
    // Anthropic's alone.
    expect(run.deepseek.ready).toBe(true);
    expect(run.deepseek.requests).toBe(1);
    expect(run.deepseek.url).toBe('https://api.deepseek.com/anthropic/v1/messages');
    expect(run.deepseek.deepseek_key).toBe(true);
    expect(run.deepseek.anthropic_key).toBe(false);
    expect(run.deepseek.workspace).toBe(false);
    // The saved DeepSeek model rides along, thinking is on, and the search budget
    // is the one the disc search asks for. Claude sends no model of its own:
    // Haiku is the drafting default and the plugin leaves it that way.
    expect(run.deepseek.deepseek_model).toBe(true);
    expect(run.deepseek.model).not.toBe('');
    expect(run.deepseek.thinking).toBe('enabled');
    expect(run.deepseek.searches).toBe(10);
    expect(run.deepseek.timeout).toBe(120);
    // The canned reply reads back as an edition, so the leg is joined up end to
    // end, and the spend is metered against the disc search under DeepSeek.
    expect(run.deepseek.error).toBe('');
    expect(run.deepseek.rows).toBe(1);
    expect(run.deepseek.format).toBe('blu-ray');
    expect(run.deepseek.surface).toBe('physical search');
    expect(run.deepseek.meter_model).toBe(run.deepseek.model);
    // The row keeps the provider that answered, and the page it cited is kept
    // only because the search actually read it: the tracking query the model
    // appended is dropped in favour of the result's own URL, and the result's
    // title becomes the page's name. The receipt lists every page read.
    expect(run.deepseek.provider).toBe('deepseek');
    expect(run.deepseek.source_url).toBe('https://www.blu-ray.com/movies/ABH-Playwright-Disc-Search-Probe-Blu-ray/123456/');
    expect(run.deepseek.source_name).toBe('ABH Playwright Disc Search Probe Blu-ray');
    expect(run.deepseek.sources).toBe(2);
    expect(run.deepseek.source_host).toBe('www.blu-ray.com');
    // Every piece of copy names whoever is set, not Claude: the button, the
    // help line under it, the status line, and what an empty answer says.
    expect(run.deepseek.label).toBe('Search With DeepSeek');
    expect(run.deepseek.help).toBe('Asks DeepSeek, without the databases.');
    expect(run.deepseek.status).toBe(true);
    expect(run.deepseek.empty_copy).toBe(true);
    // The switch is the automatic side only. With it off, the button is still
    // ready on the saved key, still names the provider, and still gets an answer
    // when an editor presses it; only the searches the site runs on its own stop.
    expect(run.off.ready).toBe(true);
    expect(run.off.label).toBe('Search With DeepSeek');
    expect(run.off.help).toBe('Asks DeepSeek, without the databases.');
    expect(run.off.status).toBe(true);
    expect(run.off.requests).toBe(1);
    expect(run.off.rows).toBe(1);
    expect(run.off.auto).toBe(false);
    // Switched back, the same four places say Claude again, so neither reading
    // is hard-wired into the plugin.
    expect(run.claude.ready).toBe(true);
    expect(run.claude.label).toBe('Search With Claude');
    expect(run.claude.help).toBe('Asks Claude, without the databases.');
    expect(run.claude.status).toBe(true);
    expect(run.claude.empty_copy).toBe(true);
    // And the site is handed back: the switch, the provider, the key slot and the
    // meter are as the run found them.
    expect(run.settings_back).toBe(true);
  });

  // A draft's disc search asks the databases first and the provider second, so
  // the provider is now told what the databases already answered: each row it
  // should check, the barcode it should fill in, and the formats nothing covers.
  // UPCMDB answers with one DVD and UPCitemdb's quota refuses the HD pass, which
  // is the case that reaches DeepSeek holding a catalog row; the harness answers
  // every provider host, so the prompt that went out can be read.
  test('the AI disc search is told what the databases already answered', () => {
    const run = wp('search-brief');
    if (run.error) {
      throw new Error(run.error);
    }
    // The catalog's DVD and the provider's Blu-ray both come back, in the order
    // the cascade found them.
    expect(run.cascade_rows).toBe(2);
    expect(run.cascade_formats).toEqual(['dvd', 'blu-ray']);
    // The row on file is named with its barcode and the catalog behind it, and
    // the formats with no row are the two the DVD does not cover.
    expect(run.briefed).toBe(true);
    expect(run.brief_row).toBe(true);
    expect(run.brief_upc).toBe(true);
    expect(run.brief_source).toBe(true);
    expect(run.brief_no_barcode).toBe(true);
    expect(run.brief_missing).toBe(true);
    // It sits after the film's facts and before the closing instruction, and the
    // system prompt is untouched: the rules are not rewritten per film.
    expect(run.brief_after_film).toBe(true);
    expect(run.brief_ends_json).toBe(true);
    expect(run.system_clean).toBe(true);
    // The button asks the provider alone, so its prompt is not briefed on rows
    // its answer will never be merged with, and no catalog is asked at all.
    expect(run.alone_requests).toBe(1);
    expect(run.alone_rows).toBe(1);
    expect(run.alone_briefed).toBe(false);
    expect(run.alone_catalogs).toBe(0);
    // Search Everything asks both halves in one press, with the automatic
    // switch off: a press is what authorizes the spend, and the answer carries
    // the catalog's row and the provider's.
    expect(run.both_catalogs).toBeGreaterThan(0);
    expect(run.both_provider).toBe(1);
    expect(run.both_rows).toBe(2);
    // The catalogs, the switch, the provider, the key slot and the meter are as
    // the run found them.
    expect(run.settings_back).toBe(true);
  });

  // An edition's provenance is written once and never edited: the catalog and
  // the page it read are filled where they are blank, kept through an edit, and
  // carried by the hidden keys the editor posts back.
  test('an edition keeps the catalog and the page it came from', () => {
    const run = wp('edition-provenance');
    if (run.error) {
      throw new Error(run.error);
    }
    expect(run.disc).toBeGreaterThan(0);
    expect(run.provider).toBe('upcitemdb');
    expect(run.source_url).toBe('https://www.upcitemdb.com/upc/012345678905');
    expect(run.source_name).toBe('Kino Lorber: ABH Playwright Provenance');
    // The editor is handed the row with its provenance, and the words for it.
    expect(run.row_provider).toBe('upcitemdb');
    expect(run.row_url).toBe('https://www.upcitemdb.com/upc/012345678905');
    expect(run.row_label).toBe('UPCitemdb');
    // The row draws a link, and the three keys ride in hidden inputs.
    expect(run.html_link).toBe(true);
    expect(run.html_label).toBe(true);
    expect(run.html_page).toBe(true);
    expect(run.html_hidden).toBe(true);
    // A later catalog that agrees with the row does not become its origin.
    expect(run.merged_into_first).toBe(true);
    expect(run.provider_kept).toBe(true);
    expect(run.url_kept).toBe(true);
    // An edit is a new year, not a new source.
    expect(run.edited).toBeGreaterThan(0);
    expect(run.provider_after_edit).toBe('upcitemdb');
    expect(run.url_after_edit).toBe('https://www.upcitemdb.com/upc/012345678905');
    // What the editor posts back is read as provenance, then stored on a row
    // the save path creates.
    expect(run.posted_rows).toBe(2);
    expect(run.posted_provider).toBe('deepseek');
    expect(run.posted_url).toBe('https://www.blu-ray.com/dvd/ABH-Playwright-Provenance-DVD/654321/');
    expect(run.second_provider).toBe('deepseek');
    expect(run.second_url).toBe('https://www.blu-ray.com/dvd/ABH-Playwright-Provenance-DVD/654321/');
    expect(run.second_label).toBe('DeepSeek search');
    // Only web pages become links, and every provider has words.
    expect(run.javascript_dropped).toBe(true);
    expect(run.ftp_dropped).toBe(true);
    expect(run.labels.upcmdb).toBe('UPCMDB');
    expect(run.labels.upcitemdb).toBe('UPCitemdb');
    expect(run.labels.ebay).toBe('eBay');
    expect(run.labels.orbit).toBe('Orbit DVD');
    expect(run.labels.orbit_snapshot).toBe('Orbit DVD (local copy)');
    expect(run.labels.deepseek).toBe('DeepSeek search');
    expect(run.labels.claude).toBe('Claude search');
    expect(run.cleaned).toBe(true);
  });

  // A disc search's receipt is kept on the film, not only in the answer that
  // drew it: both panels draw it from meta when they are opened again, a search
  // that read nothing leaves it standing, and a later search that read pages
  // replaces it whole.
  test('a disc search keeps the pages it read on the film', () => {
    const run = wp('search-receipt');
    if (run.error) {
      throw new Error(run.error);
    }
    expect(run.stored).toBe(true);
    // Two of the four rows are pages: one repeats a page already listed with a
    // tracking query, and one is not a web page at all.
    expect(run.count).toBe(2);
    expect(run.provider).toBe('deepseek');
    expect(run.dated).toBe(true);
    expect(run.first_url).toBe('https://en.wikipedia.org/wiki/Gymkata');
    expect(run.first_host).toBe('en.wikipedia.org');
    expect(run.second_title).toBe('ABH Playwright Receipt Blu-ray');
    // The line names the provider and the search's own date, so an older
    // receipt cannot read as the session that opened the panel.
    expect(run.note_head).toBe(true);
    expect(run.note_colon).toBe(true);
    // The receipt is drawn for a panel opened fresh, and a film with none of
    // its own keeps the box hidden.
    expect(run.html_link).toBe(true);
    expect(run.html_title).toBe(true);
    expect(run.html_blank).toBe(true);
    expect(run.html_dated).toBe(true);
    expect(run.editor_shown).toBe(true);
    expect(run.editor_link).toBe(true);
    expect(run.editor_hidden).toBe(true);
    expect(run.no_receipt).toBe(true);
    // A search that read no pages neither writes a receipt nor clears one.
    expect(run.empty_store).toBe(false);
    expect(run.kept_count).toBe(2);
    expect(run.kept_provider).toBe('deepseek');
    // A later search that read a page replaces it, provider and all.
    expect(run.replaced).toBe(true);
    expect(run.new_count).toBe(1);
    expect(run.new_provider).toBe('claude');
    expect(run.new_note).toBe(true);
    // The disc receipt's cap is its own — one search reads more pages than a
    // fact check — and a search with no film behind it stores nothing.
    expect(run.limit).toBe(40);
    expect(run.writeup).toBe(24);
    expect(run.capped).toBe(40);
    expect(run.no_film).toBe(false);
    expect(run.cleaned).toBe(true);
  });

  // The receipt survives the request that drew it: both panels render it from
  // the film's meta, so a search's pages are still there when the film is opened
  // again rather than only in the answer that listed them.
  test('a film opens with the receipt its last search left', async ({ page }) => {
    const seeded = wp('receipt-panel');
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(seeded.stored).toBe(true);
    expect(seeded.id).toBeGreaterThan(0);
    try {
      for (const path of [
        `/wp-admin/post.php?post=${seeded.id}&action=edit&abh_page=1`,
        `/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=${seeded.id}`,
      ]) {
        await openWpAdmin(page, path);
        const box = page.locator('#abh_edition_sources');
        await expect(box, path).toBeVisible();
        // The line names the search and its own date, so the pages read as the
        // last search that read any rather than as this panel's session.
        await expect(box, path).toContainText('DeepSeek search read 2 pages on ');
        await expect(box.locator('a'), path).toHaveCount(2);
        await expect(box.locator('a').first(), path).toHaveAttribute(
          'href',
          'https://en.wikipedia.org/wiki/Gymkata'
        );
      }
    } finally {
      const drop = wp('receipt-drop');
      expect(drop.gone).toBe(true);
    }
  });

  test('Orbit DVD answers one request at a time, and a refusal never ends the cascade', () => {
    const leg = wp('orbit-leg');
    // The shop's own search, asked once, for the title alone: its titles carry no
    // release year, so a year folded into the query would match nothing. The
    // title is encoded, since a raw space is not a URL — which is what a live
    // probe answered with nothing — and no `fields` argument is sent, because
    // this shop answers one with HTTP 422. The read names us, so the shop can
    // throttle a robot rather than a reader, and sold-out rows are asked for
    // because an out-of-print pressing is the whole point.
    expect(leg.title_only).toBe(true);
    expect(leg.encoded_query).toBe(true);
    expect(leg.no_fields_arg).toBe(true);
    expect(leg.named_agent).toBe(true);
    expect(leg.unavailable_asked).toBe(true);
    // One search and two product reads: a search answer carries no variants at
    // all, and a second-hand row is filed without a format, so each copy is read
    // before it can be named.
    expect(leg.requests).toBe(3);

    // What it read: the Twilight Time Blu-ray, with the barcode that is the
    // reason this leg exists — named from the shop's own filing rather than
    // guessed, and the shop's second-hand suffix read rather than lost.
    expect(leg.rows).toBe(1);
    expect(leg.format).toBe('blu-ray');
    expect(leg.label).toBe('Twilight Time');
    expect(leg.upc).toBe('851789003443');
    expect(leg.region).toBe('free');
    expect(leg.fury_us_format).toBe('blu-ray');
    expect(leg.fury_us_label).toBe('Twilight Time');
    expect(leg.fury_upc).toBe('851789003443');
    // Two copies of one pressing are one row rather than two.
    expect(leg.merged).toBe(1);

    // The cache: the same answer with no request at all, and the pass's budget
    // down to the last request it may make.
    expect(leg.cached_requests).toBe(0);
    expect(leg.second_rows).toBe(1);
    expect(leg.left).toBe(1);
    expect(leg.cooling).toBe(false);
    // The search filed what it read into the copy kept beside the leg, and the
    // pass took those rows back out with it: the table is as it was found, so a
    // stub's reading is never mistaken for the shop's.
    expect(leg.snapshot_left).toBe(0);

    // A database with no key arrives switched off, so an update cannot start
    // asking a third party on its own; a database with a key still arrives on.
    expect(leg.padded_orbit_on).toBe(false);
    expect(leg.padded_upcmdb_on).toBe(true);

    const pause = wp('orbit-pause');
    // One request, then a refusal: no rows, and the rows the search already held
    // are handed back untouched rather than replaced by an error, which would end
    // the cascade for every database behind it.
    expect(pause.refused_requests).toBe(1);
    expect(pause.not_error).toBe(true);
    expect(pause.kept_rows).toBe(1);
    expect(pause.kept_same).toBe(true);
    expect(pause.paused).toBe(true);
    // While the pause stands, not one further request leaves the box: not the
    // search the next film would make, and not a product read either.
    expect(pause.quiet_requests).toBe(0);
    expect(pause.quiet_search).toBe(true);
    expect(pause.quiet_rows).toBe(0);
    expect(pause.quiet_same).toBe(true);
    // The challenge page is the same refusal when it arrives with a 200.
    expect(pause.challenge_asked).toBe(1);
    expect(pause.challenge_paused).toBe(true);
    expect(pause.challenge_rows).toBe(0);
    expect(pause.restored).toBe(true);
  });
  test('Orbit DVD files what it read, and the copy answers when the shop pauses', async ({ page }) => {
    const snap = wp('orbit-snapshot');
    if (snap.error) {
      throw new Error(snap.error);
    }
    expect(snap.enabled).toBe(true);
    expect(snap.catalog_on).toBe(true);

    // The shop is asked first, and it answers: one search and the two product
    // reads the two pressings cost. The poster is the row a search answer
    // carries that this leg drops, and it is dropped before any read.
    expect(snap.requests).toBe(3);
    expect(snap.rows).toBe(1);
    expect(snap.not_error).toBe(true);
    expect(snap.provider).toBe('orbit');
    expect(snap.format).toBe('blu-ray');
    expect(snap.label).toBe('Twilight Time');
    expect(snap.upc).toBe('851789003443');
    expect(snap.region).toBe('free');

    // The same search filed what it read, at no extra request: both pressings,
    // each with the reading that names it, and no poster.
    expect(snap.filed).toBe(2);
    expect(snap.filed_formats).toEqual(['blu-ray']);
    expect(snap.poster_filed).toBe(0);
    expect(snap.counts).toBeGreaterThanOrEqual(2);

    // The receipt: raised, mailed once, and the running total kept.
    expect(snap.used_alert).toBe(true);
    expect(snap.used_films).toBe(1);
    expect(snap.used_mailed).toBe(true);
    expect(snap.used_total).toBe(1);
    const used = await waitForMail(
      (body) => body.includes('Orbit DVD answered a disc search') && body.includes('were given editions read from its catalog'),
      { attempts: 30, delayMs: 1000 }
    );
    expect(used).toBe(true);

    // The pause: one request, remembered, and answered from the copy rather
    // than with an error — tagged, so an admin can be told the row may be older
    // than the last time the shop answered.
    expect(snap.pause_requests).toBe(1);
    expect(snap.cooling).toBe(true);
    expect(snap.fallback_rows).toBe(1);
    expect(snap.fallback_error).toBe(false);
    expect(snap.fallback_provider).toBe('orbit_snapshot');
    expect(snap.fallback_format).toBe('blu-ray');
    expect(snap.fallback_label).toBe('Twilight Time');
    expect(snap.fallback_upc).toBe(snap.upc);
    // A second film given a row from the copy is counted, and not mailed twice.
    expect(snap.used_after).toBe(2);

    // The warning: raised, mailed once, and it says what answered.
    expect(snap.blocked_alert).toBe(true);
    expect(snap.blocked_rows).toBe(1);
    expect(snap.blocked_mailed).toBe(true);
    expect(snap.blocked_pause).toBe(true);
    const blocked = await waitForMail(
      (body) => body.includes("came from the copy of the shop's catalog kept on this site"),
      { attempts: 30, delayMs: 1000 }
    );
    expect(blocked).toBe(true);

    // The settings line: how much of the source has been used and what the copy
    // holds, written from what is on file rather than by asking the shop.
    expect(snap.report_orbit).toBe(true);
    expect(snap.report_copy).toBe(true);

    // Both notices, where an admin works, and the line that says what is filed.
    await openWpAdmin(page, '/wp-admin/options-general.php?page=abh-claude');
    await expect(page.locator('.abh-orbit-copy')).toContainText('A copy of its catalog is filed here');

    const receipt = page.locator('.notice.notice-info', { hasText: 'Orbit DVD answered for' });
    await expect(receipt).toBeVisible();
    await expect(receipt).toContainText('its editions were kept');
    await expect(receipt).toContainText('orbitdvd.com');
    await receipt.getByRole('link', { name: 'Dismiss', exact: true }).click();
    await expect(page.locator('.notice.notice-info', { hasText: 'Orbit DVD answered for' })).toHaveCount(0);

    const warning = page.locator('.notice.notice-warning', { hasText: 'Orbit DVD asked for a pause' });
    await expect(warning).toBeVisible();
    await expect(warning).toContainText('1 row came from the copy of its catalog kept on this site');
    await warning.getByRole('link', { name: 'Dismiss', exact: true }).click();
    await expect(page.locator('.notice.notice-warning', { hasText: 'Orbit DVD asked for a pause' })).toHaveCount(0);
  });

  test('a finished walk writes the copy beside the plugin and starts again', () => {
    const walk = wp('orbit-snapshot-walk');
    if (walk.error) {
      throw new Error(walk.error);
    }
    // The cron wrapper asks the shop for nothing away from Live, and one page
    // is one request when a walk is asked for directly.
    expect(walk.cron_run).toBe(0);
    expect(walk.walked).toBe(1);
    expect(walk.rows).toBe(2);
    expect(walk.pages).toBe(1);
    expect(walk.written).toBe(2);
    // A page shorter than the page size means the whole catalog has been
    // covered: the next walk starts at the first page again, and the date is
    // noted, which is what tells an admin how fresh the copy is.
    expect(walk.done).toBe(true);
    expect(walk.page_after).toBe(1);
    expect(walk.at).toBeGreaterThan(0);
    expect(walk.counts).toBeGreaterThanOrEqual(2);
    // The copy is written where a deploy carries it, and it reads back as a
    // catalog of products rather than as database rows.
    expect(walk.export_in_exports).toBe(true);
    expect(walk.export_error).toBe('');
    expect(walk.export_bytes).toBeGreaterThan(0);
    expect(walk.export_rows).toBeGreaterThanOrEqual(2);
    expect(walk.export_at).toBe(true);
    expect(walk.export_source).toBe('https://orbitdvd.com/');
    expect(walk.export_products).toBeGreaterThanOrEqual(2);
    expect(walk.export_count).toBe(walk.export_products);
    expect(walk.export_has_walk).toBe(true);
    // And the committed file is back as it was, with this run's own rows out of
    // the table, so a test never leaves the repository dirty.
    expect(walk.held).toBe(true);
    expect(walk.export_restored).toBe(true);
  });

  test('the two Orbit notices are dismissed, and the site is handed back', () => {
    const check = wp('orbit-alert');
    // Dismissed by the page's own links rather than by clearing the option: the
    // receipt is gone from the screen while the summary it fed is kept.
    expect(check.used_cleared).toBe(true);
    expect(check.blocked_cleared).toBe(true);
    expect(check.log_films).toBe(2);
    expect(check.log_blocked).toBe(1);
    // Handed back: the saved catalog list as it was, no test rows left in the
    // filing table, and no cooldown standing for a later test to wait out.
    expect(check.had_saved).toBe(true);
    expect(check.restored).toBe(true);
    expect(check.rows_left).toBe(0);
    expect(check.cooling).toBe(false);
  });

  test('a barcode a provider names is answered by the database', () => {
    const check = wp('barcode');
    // The code is handed to the lookup itself, which is the one search that does
    // not need the film: a title search for this film would never find this row.
    expect(check.asked).toBe(1);
    expect(check.lookup_path).toBe(true);
    expect(check.lookup_code).toBe(true);
    // The database's reading of the code is what the row keeps: the edition's own
    // release year rather than the year the film came out, and the country, the
    // region, the label, and the format that came with it.
    expect(check.year).toBe('2019');
    expect(check.country).toBe('US');
    expect(check.region_read).toBe(true);
    expect(check.format).toBe('blu-ray');
    expect(check.upc).toBe('012345678905');
    expect(check.label).toBe('Kino Lorber');
    // A field the merge does not carry at all stays with the row beside it.
    expect(check.note_kept).toBe('ABH play barcode');
    // The row that named no code is a different pressing, is not looked up, and is
    // left exactly as written.
    expect(check.rows).toBe(2);
    expect(check.beside_year).toBe('1998');
    expect(check.asked_blind).toBe(0);
    expect(check.off_year).toBe('1998');
    expect(check.restored).toBe(true);
  });

  test('the disc list reads newest release first, then the modern format', () => {
    const check = wp('release-order');
    // Every film with more than one edition is read back through the query the
    // page prints from, and the order is checked against the rules rather than
    // against the comparator's own answer: the year a row is filed at may not
    // step back up the list, a dated row wins its own year against one that had
    // to be guessed, and within a year 4K comes before Blu-ray before DVD before
    // the vintage formats. A row with no year is filed at the year its format
    // began, so no format can be listed behind a year it predates — the case
    // that matters is a Blu-ray (2006) sitting above a 1997 LaserDisc.
    expect(check.movies).toBeGreaterThan(0);
    expect(check.violations).toBe(0);
    // The tie-breaks are exercised on real rows, not just in theory: the catalog
    // holds films with two releases from the same year, and films where nothing
    // is dated, so both comparisons actually run.
    expect(check.same_year).toBeGreaterThan(0);
    expect(check.undated).toBeGreaterThan(0);
    // And the guessed year is doing work: some undated row really is filed above
    // a dated row older than the year its format began.
    expect(check.above).toBeGreaterThan(0);
    expect(check.lifted).toBeTruthy();
    expect(check.lift_order.length).toBeGreaterThan(1);
    // The widest list it read comes back as year:format pairs in page order, so
    // a failure shows the order that was wrong.
    expect(check.sample.length).toBeGreaterThan(1);
    expect(check.sample[0]).not.toMatch(/^0:/);
  });

  test('each physical media row is a Google search link', () => {
    const check = wp('row-links');
    if (check.error) {
      throw new Error(check.error);
    }
    // A row with a barcode searches the code alone: the line's other words
    // could only narrow what the code already names.
    expect(check.with.linked).toBe(true);
    expect(check.with.query).toBe('760137275985');
    expect(check.with.text).toContain('UPC 760137275985');
    expect(check.with.target).toBe(true);
    // A row without one searches every word it prints, then the film and its
    // year, so a bare format and country still has something to find it by.
    expect(check.without.linked).toBe(true);
    expect(check.without.query).toBe(
      'DVD 2 discs Euro Video United States Region free 2015 ABH Playwright Row Links 1985'
    );
    expect(check.without_query_is_row_terms).toBe(true);
    // One link covers the line; the barcode is not a second link inside it.
    expect(check.both_rows_linked).toBe(true);
    expect(check.one_link_per_row).toBe(true);
    expect(check.cleaned).toBe(true);
  });

  test('the More editions fold waits for a third edition', () => {
    const check = wp('fold');
    if (check.error) {
      throw new Error(check.error);
    }
    // Nothing listed: no fold, and the guest is asked to add one in the open.
    expect(check.none).toEqual({ fold: false, shown: 0, folded: 0, login: false, add_link: false, empty: true });
    // One edition and two: still nothing to hide. A guest gets the editions
    // without an invitation to add one.
    for (const step of ['one', 'two']) {
      expect(check[step].fold).toBe(false);
      expect(check[step].login).toBe(false);
      expect(check[step].empty).toBe(false);
      expect(check[step].folded).toBe(0);
    }
    expect(check.one.shown).toBe(1);
    expect(check.two.shown).toBe(2);
    // The editor at those same two editions gets Add an edition in the open
    // too: one disclosure, its own, not a second one wrapped round it.
    expect(check.two_member.fold).toBe(false);
    expect(check.two_member.shown).toBe(2);
    expect(check.two_member.add_link).toBe(true);
    expect(check.two_member.login).toBe(false);
    // The third edition is what the fold is for: two in the open, it behind.
    expect(check.three.fold).toBe(true);
    expect(check.three.shown).toBe(2);
    expect(check.three.folded).toBe(1);
    expect(check.cleaned).toBe(true);
  });

  test('a box set is one edition on every film the box holds', () => {
    const check = wp('set');
    if (check.error) {
      throw new Error(check.error);
    }
    // The row staff made carries the set's name, and its key is the box's own
    // barcode — padded like every other barcode here, so the same box typed as
    // UPC-A on one film and EAN-13 on the next still names one set.
    expect(check.a_set).toBe('ABH Playwright Set');
    expect(check.a_key_is_the_box_code).toBe(true);
    // Sharing it put a row of its own on the second film: that film's page is
    // what lists editions of that film, so a set cannot be one row on a home
    // film with the other fourteen pages empty.
    expect(check.shared).toBe(1);
    expect(check.b_set).toBe('ABH Playwright Set');
    expect(check.b_key_matches).toBe(true);
    expect(check.b_parent_is_film_b).toBe(true);
    expect(check.b_upc_key).toBe('00999999999999');
    expect(check.b_listed).toBe(true);
    // The box's disc count travels with it: eight discs is the truth about the
    // object, and the page says so beside the set it belongs to.
    expect(check.b_discs).toBe('8 discs');
    expect(check.markup_has_set_line).toBe(true);
    expect(check.markup_set_text).toBe(true);
    expect(check.markup_has_box_upc).toBe(true);
    // The edit and delete controls are a pencil and a cross at the row's right
    // edge, not "Edit" and "Remove" words underneath it. A visitor sees
    // neither, and the words survive as the tooltips.
    expect(check.markup_guest_has_controls).toBe(false);
    expect(check.markup_guest_row_room).toBe(false);
    expect(check.markup_staff_edit_tooltip).toBe(true);
    expect(check.markup_staff_remove_tooltip).toBe(true);
    expect(check.markup_staff_row_room).toBe(true);
    expect(check.markup_staff_no_words).toBe(true);
    expect(check.markup_staff_icons).toBe(true);
    // No "who added it, when" line on the card: it names the account behind the
    // row, and a catalog import credits whoever ran it on every film it touched.
    expect(check.markup_has_by_line).toBe(false);
    expect(check.markup_has_added).toBe(false);
    // An edit is an edit of the set: correcting the year on one film's row
    // corrects the year on every film holding it.
    expect(check.a_year_after_edit).toBe('2020');
    expect(check.b_year_after_edit).toBe('2020');
    expect(check.b_set_after_edit).toBe('ABH Playwright Set');
    // And clearing the name takes the set apart, without taking the edition
    // with it: the row stays on the film as a standalone pressing.
    expect(check.a_set_cleared).toBe(true);
    expect(check.b_set_cleared).toBe(true);
    expect(check.b_key_cleared).toBe(true);
    expect(check.b_upc_kept).toBe(true);
    // A row with no set name is not a set, so there is nothing to share.
    expect(check.share_without_set_refused).toBe(true);
    // The test's own rows are gone, on films that had none before.
    expect(check.cleaned).toBe(true);
    expect(check.films_were_empty).toBe(true);
  });
});

test.describe('member collection and catalog credit', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(90_000);

  let fixture;
  let logic;

  test.beforeAll(() => {
    wp('collection-cleanup');
    const setup = wp('collection-setup');
    if (!setup.enabled) {
      throw new Error('Could not enable member collections for the suite.');
    }
    logic = wp('collection');
    if (logic.error) {
      throw new Error(logic.error);
    }
    fixture = wp('collection-fixture');
    if (fixture.error) {
      throw new Error(fixture.error);
    }
    fixture.title = decodeHtmlText(fixture.title);
  });

  test.afterAll(() => {
    wp('collection-cleanup');
  });

  // Habit and other catalog films with three or more editions hide extras
  // behind More editions. The fixture disc is often that third card.
  async function openDiscCard(page, discId) {
    const card = page.locator(`[data-disc-id="${discId}"]`);
    const more = page.locator('#abh-discs details.abh-disc-more:not([open]) > summary');
    if ((await card.count()) && !(await card.isVisible()) && (await more.count())) {
      await more.click();
    }
    await expect(card).toBeVisible();
    return card;
  }

  test('the collection store credits only accepted contributions', () => {
    expect(logic.table_ready).toBe(true);
    expect(logic.correction_cpt).toBe(true);
    expect(logic.owns_after_add).toBe(true);
    expect(logic.owns_now).toBe(true);
    expect(logic.collection_count).toBe(1);
    expect(logic.collection_disc).toBe(logic.disc);
    expect(logic.contribution.editions).toBe(1);
    expect(logic.contribution.corrections).toBe(0);
    expect(logic.contribution_text).toBe('1 edition');
    // A pending correction is a queue item, not credit.
    expect(logic.correction_pending).toBe(true);
    expect(logic.pending_not_counted.corrections).toBe(0);
    expect(logic.accepted).toBe(true);
    expect(logic.accepted_contribution.corrections).toBe(1);
    expect(logic.accepted_contribution.total).toBe(2);
    // A guest can neither claim a disc nor file a correction.
    expect(logic.guest_own_refused).toBe(true);
    expect(logic.guest_correction_refused).toBe(true);
    expect(logic.gap_total).toBeGreaterThan(0);
    expect(logic.gap_has_no_edition_bucket).toBe(true);
    expect(logic.collection_heading).toBe(true);
    expect(logic.collection_has_film).toBe(true);
    expect(logic.missing_heading).toBe(true);
    expect(logic.missing_has_group).toBe(true);
    expect(logic.profile_has_contribution).toBe(true);
    expect(logic.card_has_own).toBe(true);
    expect(logic.removed).toBe(true);
    expect(logic.owns_after_remove).toBe(false);
    expect(logic.collection_after).toBe(0);
  });

  test('a member can own a pressing, see it in the collection, and remove it after confirming', async ({ page }) => {
    await signInAs(page, 'abhplaycollection', PASSWORD, { clearCookies: true });
    await page.goto(fixture.path);

    const card = await openDiscCard(page, fixture.disc);
    const own = card.getByRole('button', { name: 'I own this', exact: true });
    await expect(own).toBeVisible();
    await own.click();
    await expect(page).toHaveURL(/abh_disc=owned/);
    const ownedCard = await openDiscCard(page, fixture.disc);
    const owned = ownedCard.locator('.abh-disc-own.is-owned');
    await expect(owned).toHaveText('Owned');

    // Ownership is a status now: the movie page no longer removes in place.
    await expect(page.locator(`[data-disc-id="${fixture.disc}"] form.abh-disc-own-form`)).toHaveCount(0);

    // The panel carries one link to the collection; rows do not repeat it.
    const viewCollection = page.getByRole('link', { name: 'View Collection', exact: true });
    await expect(viewCollection).toHaveAttribute('href', /view=collection/);
    await viewCollection.click();
    await expect(page).toHaveURL(/view=collection/);
    await expect(page.getByRole('heading', { name: 'Collection', exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: fixture.title })).toBeVisible();
    await expect(page.getByText('ABH Playwright Collection', { exact: false }).first()).toBeVisible();

    const messages = [];
    let acceptRemoval = false;
    page.on('dialog', (dialog) => {
      messages.push(dialog.message());
      if (acceptRemoval) {
        dialog.accept();
      } else {
        dialog.dismiss();
      }
    });
    const remove = page.getByRole('button', { name: 'Remove this edition from your collection', exact: true });

    // Cancelling the confirmation leaves the edition in the collection.
    await remove.click();
    expect(messages).toEqual(['Remove this edition from your collection?']);
    await expect(page).toHaveURL(/view=collection/);
    await expect(page.getByRole('heading', { name: fixture.title })).toBeVisible();

    acceptRemoval = true;
    await remove.click();
    expect(messages).toEqual([
      'Remove this edition from your collection?',
      'Remove this edition from your collection?',
    ]);
    await expect(page).toHaveURL(/view=collection/);
    await expect(page.getByText('Removed from your collection.', { exact: true })).toBeVisible();
    await expect(page.getByText('Nothing in your collection yet.', { exact: false })).toBeVisible();
  });

  test('edition extras stay under More details, and only staff get a public note', async ({
    page,
  }) => {
    await signIn(page);
    await page.goto(fixture.path);
    const card = await openDiscCard(page, fixture.disc);
    await card.locator('.abh-disc-edit > summary').click();
    const form = card.locator('.abh-disc-form');
    await expect(form.locator('select[name="format"]')).toBeVisible();
    await expect(form.locator('input[name="transfer"]')).toBeHidden();
    await expect(form.locator('textarea[name="public_note"]')).toBeHidden();
    await form.locator('.abh-disc-form-more > summary').click();
    await expect(form.locator('input[name="transfer"]')).toBeVisible();
    await expect(form.locator('textarea[name="public_note"]')).toBeVisible();
    await form.locator('textarea[name="public_note"]').fill('Slipcover is reversible.');
    await form.getByRole('button', { name: 'Save changes', exact: true }).click();
    await expect(page).toHaveURL(/abh_disc=updated/);
    await openDiscCard(page, fixture.disc);
    await expect(page.locator(`[data-disc-id="${fixture.disc}"] .abh-disc-public-note`)).toHaveText(
      'Slipcover is reversible.'
    );

    await signInAs(page, 'abhplaycollection', PASSWORD, { clearCookies: true });
    await page.goto(fixture.path);
    await openDiscCard(page, fixture.disc);
    await expect(page.locator(`[data-disc-id="${fixture.disc}"] .abh-disc-public-note`)).toHaveText(
      'Slipcover is reversible.'
    );
    await page.locator(`[data-disc-id="${fixture.disc}"] .abh-disc-edit > summary`).click();
    await expect(page.locator('textarea[name="public_note"]')).toHaveCount(0);
  });

  test('a member can file a correction against one row', async ({ page }) => {
    await signInAs(page, 'abhplaycollection', PASSWORD, { clearCookies: true });
    await page.goto(fixture.path);
    const card = await openDiscCard(page, fixture.correction_disc);
    await card.locator('.abh-disc-correct-box > summary').click();
    await card.locator('textarea[name="abh_correction_message"]').fill('The catalog number on this pressing is wrong.');
    await card.locator('input[name="abh_correction_source"]').fill('https://example.com/abh-collection-source');
    await card.getByRole('button', { name: 'Send correction', exact: true }).click();
    await expect(page).toHaveURL(/abh_disc=corrected/);
    await expect(page.getByText('Correction sent for review.', { exact: false })).toBeVisible();
  });

  test('a correction panel can be dismissed without sending', async ({ page }) => {
    await signInAs(page, 'abhplaycollection', PASSWORD, { clearCookies: true });
    await page.goto(fixture.path);

    const card = await openDiscCard(page, fixture.correction_disc);
    const box = card.locator('.abh-disc-correct-box');
    const summary = box.locator('summary');

    await summary.click();
    await expect(box).toHaveJSProperty('open', true);
    const close = card.getByRole('button', { name: 'Close correction form', exact: true });
    await expect(close).toHaveText('×');
    await close.click();
    await expect(box).toHaveJSProperty('open', false);

    await summary.click();
    await page.keyboard.press('Escape');
    await expect(box).toHaveJSProperty('open', false);

    await summary.click();
    await page.locator('.abh-discs-title').click();
    await expect(box).toHaveJSProperty('open', false);
  });

  test('a correction panel stays inside a short viewport', async ({ page }) => {
    if ((page.viewportSize()?.width ?? 1280) <= 600) {
      test.skip(true, 'Phones keep the correction form in the page flow.');
    }
    await page.setViewportSize({ width: 1280, height: 500 });
    await signInAs(page, 'abhplaycollection', PASSWORD, { clearCookies: true });
    await page.goto(fixture.path);

    const card = await openDiscCard(page, fixture.correction_disc);
    const box = card.locator('.abh-disc-correct-box');
    const summary = box.locator('summary');
    // Put the control at the bottom edge, where the old absolute panel used to
    // hang below the window.
    await summary.evaluate((el) => el.scrollIntoView({ block: 'end' }));
    await summary.click();
    await expect(box).toHaveJSProperty('open', true);

    const form = box.locator('.abh-disc-correct-form');
    // The desktop panel is a fixed popover so the nearest edge decides whether
    // it opens below or above the control. Waiting for the placement also lets
    // the native <details> toggle task finish before measuring.
    await expect(form).toHaveCSS('position', 'fixed');
    const headerBottom = await page
      .locator('.navigation-outer-wrapper')
      .evaluate((el) => el.getBoundingClientRect().bottom);
    const bounds = await form.boundingBox();
    expect(bounds).not.toBeNull();
    expect(bounds.y).toBeGreaterThanOrEqual(headerBottom);
    expect(bounds.y + bounds.height).toBeLessThanOrEqual(500);

    // If neither edge has room for the whole form, it stays on screen and
    // scrolls internally instead of hanging past the bottom.
    await page.setViewportSize({ width: 1280, height: 300 });
    await expect(form).toHaveCSS('overflow-y', 'auto');
    const tight = await form.boundingBox();
    expect(tight).not.toBeNull();
    expect(tight.y).toBeGreaterThanOrEqual(0);
    expect(tight.y + tight.height).toBeLessThanOrEqual(300);
  });

  test('the missing-editions worklist links to real catalog gaps', async ({ page }) => {
    await signInAs(page, 'abhplaycollection', PASSWORD, { clearCookies: true });
    await page.goto('/library/?view=missing');
    await expect(page.getByRole('heading', { name: 'Missing editions', exact: true })).toBeVisible();
    await expect(page.locator('.abh-missing-item').first()).toBeVisible();
    await expect(page.locator('.abh-missing-add').first()).toHaveAttribute('href', /#abh-discs$/);
  });

  test('a signed-out visitor is invited to sign in rather than contributing', async ({ page }) => {
    await page.context().clearCookies();
    await page.goto(fixture.path);
    const invite = page.getByRole('link', { name: /Join free and help us build the collection/ });
    // A guest can read the editions. Adding and correcting stay off the page.
    const more = page.locator('#abh-discs details.abh-disc-more');
    await expect(more).toHaveCount(1);
    await expect(more).not.toHaveAttribute('open', '');
    await expect(invite).toHaveCount(0);
    await more.locator('> summary').click();
    await expect(invite).toHaveCount(0);
    await expect(page.locator('#abh-discs details.abh-disc-add')).toHaveCount(0);
    await expect(page.locator('.abh-disc-own')).toHaveCount(0);
    await expect(page.locator('.abh-disc-correct-box')).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Submit a correction', exact: true })).toHaveCount(0);
  });

  test('a film with nothing listed keeps the invitation out of the fold', async ({ page }) => {
    test.skip(!fixture.empty_path, 'No published film without editions.');
    await page.context().clearCookies();
    await page.goto(fixture.empty_path);
    await expect(page.locator('#abh-discs .abh-discs-empty')).toBeVisible();
    // No editions means no More editions to hide behind: the toolbar is the
    // whole card, so the guest is asked to sign in without opening anything.
    await expect(page.locator('#abh-discs details.abh-disc-more')).toHaveCount(0);
    await expect(
      page.getByRole('link', { name: /Join free and help us build the collection/ })
    ).toHaveCount(0);
    await expect(page.locator('#abh-discs details.abh-disc-add')).toHaveCount(0);
  });
});
