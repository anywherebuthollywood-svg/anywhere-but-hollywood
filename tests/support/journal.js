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

function journalAddWatch(sheet) {
  return sheet.getByRole('button', { name: 'Add watch', exact: true });
}

function journalAddNote(sheet) {
  return sheet.getByRole('button', { name: 'Add note', exact: true });
}

async function startJournalWatch(page) {
  const journal = journalSheet(page);
  const watch = inplaceWatchRow(journal);
  const watchUp = (await watch.count()) > 0 && (await watch.first().isVisible());
  if (!watchUp) {
    await journalAddWatch(journal).click();
  }
  const today = journal.locator('.abh-journal-today-chip');
  if (!(await today.evaluate((el) => el.classList.contains('is-active')))) {
    await today.locator('.abh-journal-chip-main').click();
    await expect(today).toHaveClass(/is-active/);
  }
  await expect(journal.locator('.movie-page-hero-journal-editor')).toBeHidden();
  await expect(inplaceWatchRow(journal)).toBeVisible();
  await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
  return journal;
}

async function startJournalNote(page) {
  const journal = journalSheet(page);
  const note = inplaceNoteRow(journal);
  const noteUp = (await note.count()) > 0 && (await note.first().isVisible());
  if (!noteUp) {
    await journalAddNote(journal).click();
  }
  await expect(journal.locator('.movie-page-hero-journal-editor')).toBeHidden();
  await expect(inplaceNoteRow(journal)).toBeVisible();
  await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
  return journal;
}

async function waitForJournalSave(page, journal) {
  const sheet = journal || journalSheet(page);
  await expect(sheet.locator('.movie-page-hero-journal-editor')).toBeHidden();
  // Movie pages reopen the date form when the saved journal still has no date.
  if (!/\/movie\//.test(new URL(page.url()).pathname)) {
    await expect(sheet.locator('.journal-viewing.is-inplace')).toHaveCount(0, { timeout: 15_000 });
    await expect(sheet.locator('.abh-library-inplace-chips')).toHaveCount(0);
    await expect(sheet.locator('.abh-journal-scheduled-hint')).toHaveCount(0);
  }
}

function watchMovieReload(page) {
  if (!/\/movie\//.test(new URL(page.url()).pathname)) {
    return Promise.resolve();
  }
  // Movie-page saves reload after the stack sparkle, and a navigation started
  // before that reload is aborted. The page that is still opening fires its
  // own load first, so wait for the document that replaces the marked one.
  let armed = false;
  let sawLoad = false;
  let settled = false;
  const ready = page.evaluate(() => {
    window.__abhReloadMark = true;
  }).then(() => {
    armed = true;
  }).catch(() => null);

  return new Promise((resolve) => {
    const finish = (value) => {
      if (settled) return;
      settled = true;
      clearTimeout(timer);
      page.off('load', onLoad);
      resolve(value);
    };
    const consider = async () => {
      if (settled || !armed || !sawLoad) return;
      const marked = await page.evaluate(() => window.__abhReloadMark === true).catch(() => null);
      if (marked === false) {
        await page.waitForLoadState('domcontentloaded').catch(() => null);
        finish();
      }
    };
    const onLoad = () => {
      sawLoad = true;
      consider();
    };
    const timer = setTimeout(() => finish(null), 15_000);
    page.on('load', onLoad);
    ready.then(() => consider());
  });
}

async function pickJournalFormat(sheet, format = 'Streaming') {
  const journal = sheet;
  await journal.getByRole('button', { name: 'Format' }).click();
  await journal.locator('.abh-journal-format-opt', { hasText: format }).click();
  await expect(inplaceWatchRow(journal).locator('select.abh-library-viewing-format-input')).toHaveValue(format);
}

async function saveJournalInplace(page, sheet, opts = {}) {
  const journal = sheet || journalSheet(page);
  const save = journal.locator('.abh-library-inplace-save');
  await expect(save).toBeVisible();
  const pending = page.waitForResponse((res) => {
    if (!res.url().includes('admin-ajax.php')) return false;
    const posted = res.request().postData() || '';
    return posted.includes('action=abh_save_library');
  }, { timeout: 15_000 });
  const reloaded = watchMovieReload(page);
  if (opts.enter) await page.keyboard.press('Enter');
  else await save.evaluate((el) => el.click());
  await pending;
  await reloaded;
  await page.waitForLoadState('domcontentloaded').catch(() => {});
  await waitForJournalSave(page, journal);
}

module.exports = {
  watchMovieReload,
  journalSheet,
  journalAddWatch,
  journalAddNote,
  inplaceCard,
  inplaceWatchRow,
  inplaceNoteRow,
  inplaceShareBox,
  startJournalWatch,
  startJournalNote,
  pickJournalFormat,
  saveJournalInplace,
  waitForJournalSave,
};
