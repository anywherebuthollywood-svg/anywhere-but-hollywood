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

async function startJournalWatch(page) {
  const journal = journalSheet(page);
  // Saw it on a movie page opens this same form; reuse it if it is already up.
  if ((await inplaceWatchRow(journal).count()) === 0) {
    await journal.locator('.movie-page-hero-journal-add-watch').click();
  }
  await expect(journal.locator('.movie-page-hero-journal-editor')).toBeHidden();
  await expect(inplaceWatchRow(journal)).toBeVisible();
  await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
  return journal;
}

async function startJournalNote(page) {
  const journal = journalSheet(page);
  await journal.locator('.movie-page-hero-journal-add-note').click();
  await expect(journal.locator('.movie-page-hero-journal-editor')).toBeHidden();
  await expect(inplaceNoteRow(journal)).toBeVisible();
  await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
  return journal;
}

async function waitForJournalSave(page, journal) {
  const sheet = journal || journalSheet(page);
  await expect(sheet.locator('.journal-viewing.is-inplace')).toHaveCount(0, { timeout: 15_000 });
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
  await save.click();
  await pending;
  await page.waitForLoadState('domcontentloaded').catch(() => {});
  await waitForJournalSave(page, journal);
}

module.exports = {
  journalSheet,
  inplaceCard,
  inplaceWatchRow,
  inplaceNoteRow,
  startJournalWatch,
  startJournalNote,
  saveJournalInplace,
  waitForJournalSave,
};
