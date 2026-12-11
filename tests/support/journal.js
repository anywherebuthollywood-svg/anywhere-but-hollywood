const { expect } = require('@playwright/test');

function journalSheet(page) {
  return page.locator('.movie-page-hero-journal');
}

function inplaceCard(sheet) {
  return sheet.locator('.journal-viewing.is-inplace');
}

function inplaceWatchRow(sheet) {
  return sheet.locator('.journal-viewing.is-inplace .abh-library-viewing');
}

function inplaceNoteRow(sheet) {
  return sheet.locator('.journal-viewing.is-inplace .abh-library-note-row');
}

function inplaceShareBox(sheet) {
  return inplaceCard(sheet).getByRole('checkbox', { name: 'Share as comment' });
}

async function startJournalWatch(page) {
  const journal = journalSheet(page);
  // Saw it on a movie page opens this same form with a date already on;
  // reuse it. The header + is note-first, so a watch from there needs Add date.
  const watch = inplaceWatchRow(journal);
  const watchUp = (await watch.count()) > 0 && (await watch.first().isVisible());
  if (!watchUp) {
    if ((await journal.locator('.journal-viewing.is-inplace').count()) === 0) {
      await journal.locator('.movie-page-hero-journal-add').click();
    }
    await journal.getByRole('button', { name: 'Add date' }).click();
    await expect(journal.getByRole('button', { name: 'Today' })).toBeVisible();
    await journal.getByRole('button', { name: 'Today' }).click();
  }
  await expect(journal.locator('.movie-page-hero-journal-editor')).toBeHidden();
  await expect(inplaceWatchRow(journal)).toBeVisible();
  await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
  return journal;
}

async function startJournalNote(page) {
  const journal = journalSheet(page);
  if ((await journal.locator('.journal-viewing.is-inplace').count()) === 0) {
    await journal.locator('.movie-page-hero-journal-add').click();
  }
  await expect(journal.locator('.movie-page-hero-journal-editor')).toBeHidden();
  await expect(inplaceNoteRow(journal)).toBeVisible();
  await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
  return journal;
}

async function waitForJournalSave(page, journal) {
  const sheet = journal || journalSheet(page);
  await expect(sheet.locator('.journal-viewing.is-inplace')).toHaveCount(0, { timeout: 15_000 });
  await expect(sheet.locator('.abh-library-inplace-chips')).toHaveCount(0);
  await expect(sheet.locator('.abh-journal-scheduled-hint')).toHaveCount(0);
  await expect(sheet.locator('.movie-page-hero-journal-editor')).toBeHidden();
}

async function saveJournalInplace(page, sheet) {
  const journal = sheet || journalSheet(page);
  const save = journal.locator('.abh-library-inplace-save');
  await expect(save).toBeVisible();
  const pending = page.waitForResponse((res) => {
    if (!res.url().includes('admin-ajax.php')) return false;
    const posted = res.request().postData() || '';
    return posted.includes('action=abh_save_library');
  }, { timeout: 15_000 });
  await save.evaluate((el) => el.click());
  await pending;
  await page.waitForLoadState('domcontentloaded').catch(() => {});
  await waitForJournalSave(page, journal);
}

module.exports = {
  journalSheet,
  inplaceCard,
  inplaceWatchRow,
  inplaceNoteRow,
  inplaceShareBox,
  startJournalWatch,
  startJournalNote,
  saveJournalInplace,
  waitForJournalSave,
};
