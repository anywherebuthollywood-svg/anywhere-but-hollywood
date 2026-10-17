const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { PASSWORD, dismissAdminEmailConfirm, signIn: signInAs } = require('./support/nav');

const ADMIN = 'abhplayadmin';
const DRAFT =
  'Gymkata was shot in Yugoslavia at Jadran Film, and its star was a gold medal gymnast.';
// What the drafting call answers with when the panel asks for a re-draft. It is
// a different draft on purpose: the spec has to see the box change.
const REDRAFT =
  'A gold medal gymnast was sent to Parmistan, and the film that came back was shot at Jadran Film in Yugoslavia.';
// The line the door sends back after a check: the record it left on the film,
// read back ready to show. Neither panel builds it, so this is what the screen
// under the writeup box has to say, word for word.
const CHECKED =
  'Last checked with DeepSeek on 14 Oct 2026, 09:20: 1 claim flagged. That check covers the writeup on the film.';
// The receipt the door sends for the pages a check read, laid out. Neither
// panel builds it, so this is the block that has to appear under the record
// line, word for word — staff only, and a receipt rather than citations.
const SOURCES =
  '<p class="abh-writeup-sources-head"><strong>Sources</strong> <span class="description">' +
  'The 2 pages the check on 14 Oct 2026, 09:20 read with DeepSeek. ' +
  'Staff only: these are the pages the check consulted, not citations for the writeup.</span></p>' +
  '<ul>' +
  '<li><a href="https://en.wikipedia.org/wiki/Gymkata" target="_blank" rel="noopener noreferrer">Gymkata - Wikipedia</a> ' +
  '<span class="abh-writeup-sources-host">en.wikipedia.org</span></li>' +
  '<li><a href="https://www.imdb.com/title/tt0089243/" target="_blank" rel="noopener noreferrer">Gymkata (1985) - IMDb</a> ' +
  '<span class="abh-writeup-sources-host">www.imdb.com</span></li>' +
  '</ul>';

// Nothing here spends: the answer a check would get is served by the route, so
// both panels can be driven end to end at no cost, including the states that
// only appear after a real reply. The door, the key hygiene, the meter and the
// request body itself are pinned against the live site by
// tests/support/fact-check-live.php, which this spec arms and disarms.
function wp(action, file = 'fact-check-live.php') {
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

async function signIn(page) {
  const admin = wp('ensure', 'admin.php');
  if (admin.error) {
    throw new Error(admin.error);
  }
  await signInAs(page, ADMIN, PASSWORD, { clearCookies: true });
  await dismissAdminEmailConfirm(page);
  await page.waitForLoadState('domcontentloaded');
}

/**
 * Answers every fact check from the browser instead of from DeepSeek, and keeps
 * the form each panel posted so the panel can be checked against what it sent.
 */
async function answerChecks(page, state) {
  await page.route('**/admin-ajax.php', async (route) => {
    const posted = route.request().postData() || '';
    // A re-draft is the drafting call, not the check. It is answered from here
    // too, so the button can be driven without a key and without spending, and
    // the body is kept so what the panel sent can be read back.
    if (posted.includes('abh_claude_draft')) {
      state.drafts = state.drafts || [];
      // The first drafting call a page makes is a first draft; the second, when
      // there is one, is the re-draft. Separate answers let a spec see the box
      // change between them, which is the whole point of the round.
      const first = state.drafts.length === 0;
      state.drafts.push(posted);
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          data: {
            writeup: (first && state.draft) || state.redraft || REDRAFT,
            tokens: [],
            borrowings: [],
            plot_note: '',
            examples: 0,
          },
        }),
      });
      return;
    }
    if (!posted.includes('abh_claude_fact_check')) {
      await route.continue();
      return;
    }
    state.posts.push(posted);
    if (state.delayMs) {
      // A real check is out for a minute or two, which is the state the wait
      // row exists for. Hold the answer so the spec can see it in that state.
      await new Promise((resolve) => setTimeout(resolve, state.delayMs));
    }
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: {
          report: state.report,
          provider: 'DeepSeek',
          seconds: state.seconds || 13,
          // What the door sends when the report repeats the film's own
          // synopsis or tagline. The panel shows these under the report.
          borrowings: state.borrowings || [],
          // And the record it left on the film, as one line for the panel to
          // show under the writeup box. Empty is what a check with no film to
          // hang a record on sends, and the line stays away for it.
          checked: state.checked || '',
          // The receipt for the pages it read, laid out by the door. Empty is
          // a film with no receipt on file, and the box stays away.
          sources_html: state.sourcesHtml || '',
        },
      }),
    });
  });
}

test.describe('the fact check button', { tag: '@local' }, () => {
  test.setTimeout(60_000);

  let film;

  test.beforeAll(() => {
    const armed = wp('ensure');
    if (!armed.ok || !armed.movie) {
      throw new Error(`the check could not be armed: ${JSON.stringify(armed)}`);
    }
    film = armed.movie;
  });

  test.afterAll(() => {
    // The switch, the provider and the key go back exactly as they were found,
    // so the site is not left handing a Fact Check button to anyone.
    wp('cleanup');
  });

  test('Compose checks the draft and leaves the draft alone', async ({ page }) => {
    const state = {
      posts: [],
      // In the shape the door sends: a hyphen, the claim as written, what the
      // search found, and the source. The panel reads findings out of that
      // shape, so a report written any other way is not something to draft by.
      report: '- A gold medal win is unconfirmed - no source lists it - no source found.',
      checked: CHECKED,
      sourcesHtml: SOURCES,
      borrowings: [
        {
          source: 'the TMDB synopsis',
          words: 16,
          text: 'a gymnast is sent to the country of Parmistan to compete in a deadly contest',
        },
      ],
    };
    await answerChecks(page, state);
    await signIn(page);
    await page.goto(`/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=${film.id}`, {
      waitUntil: 'domcontentloaded',
    });

    const btn = page.locator('#abh_fact_check');
    const panel = page.locator('#abh_fact_check_box');
    const report = page.locator('#abh_fact_check_report');
    const box = page.locator('#abh_writeup');
    const sources = page.locator('#abh_fact_check_sources');
    await expect(btn).toBeVisible();
    // The panel stays out of the way until it has something to say.
    await expect(panel).toBeHidden();
    // So does the receipt: the film has none on file until a check runs.
    await expect(sources).toBeHidden();

    // An empty box is caught on the page, before a cent is spent.
    await box.fill('');
    await btn.click();
    await expect(panel).toHaveClass(/is-error/);
    await expect(report).toHaveText('Draft or paste a writeup first, then check it.');
    expect(state.posts).toHaveLength(0);

    // A real draft goes to the one handler, with the film it belongs to.
    await box.fill(DRAFT);
    await btn.click();
    await expect(report).toHaveText(state.report);
    // The reply carries the wall clock, so even a clean report reads as work
    // that really ran, and the answer is on the screen the button was on.
    // It lands under the writeup box, which is a screen below the button on a
    // laptop, so the panel has to bring itself up to be seen at all.
    await expect(page.locator('#abh_fact_check_meta')).toContainText(
      'Checked against the web with DeepSeek in 13 seconds'
    );
    await expect(panel).toBeInViewport();
    await expect(box).toHaveValue(DRAFT);
    expect(state.posts).toHaveLength(1);
    expect(state.posts[0]).toContain('abh_claude_fact_check');
    expect(state.posts[0]).toContain(DRAFT);
    expect(state.posts[0]).toContain(String(film.id));

    // The check is judged against the film's own synopsis now, so a report that
    // comes back in TMDB's words is called out under it, in its own box, before
    // anyone copies a line into the post.
    const borrowed = page.locator('#abh_fact_check_borrowed');
    await expect(borrowed).toBeVisible();
    await expect(borrowed).toContainText(
      "This report repeats a passage from the film's own synopsis or tagline."
    );
    await expect(borrowed).toContainText('Do not paste that wording into the post.');
    await expect(borrowed).toContainText('the TMDB synopsis');
    await expect(borrowed).toContainText(state.borrowings[0].text);
    await expect(borrowed).toContainText('16 words');

    // The check leaves a record on the film, and the panel shows it under the box
    // it judged: who ran it, how much it flagged, and whether the text has moved
    // since. The door builds the line, so this is the reply, word for word.
    const record = page.locator('#abh_fact_check_record');
    await expect(record).toBeVisible();
    await expect(record).toHaveText(state.checked);
    // The pages the check read arrive laid out by the door, under the line:
    // two links, each with its host, and the sentence that says what they are.
    await expect(sources).toBeVisible();
    await expect(sources).toContainText(
      'The 2 pages the check on 14 Oct 2026, 09:20 read with DeepSeek.'
    );
    await expect(sources).toContainText('not citations for the writeup');
    await expect(sources.locator('a')).toHaveCount(2);
    await expect(sources.locator('a').first()).toHaveAttribute(
      'href',
      'https://en.wikipedia.org/wiki/Gymkata'
    );

    // The report names the claims a search would not stand behind, and the one
    // control in this panel that touches the writeup hands them back to the
    // draft. It asks first, the way Draft With Claude does, because it replaces
    // the same box, and the report goes with the writeup it judged rather than
    // sitting over a draft it never saw.
    const redo = page.locator('#abh_fact_check_redo');
    await expect(redo).toBeVisible();
    page.once('dialog', (dialog) => dialog.accept());
    await redo.click();
    await expect(box).toHaveValue(REDRAFT);
    await expect(report).toHaveText(
      'A new draft is in the box. That report was about the last one. Run the check again to judge this one.'
    );
    await expect(redo).toBeHidden();
    // The findings travel under the name the door reads, and nothing else does:
    // a hook a check may add is material for the Angle box, not a correction.
    expect(state.drafts).toHaveLength(1);
    expect(state.drafts[0]).toContain('abh_claude_draft');
    expect(state.drafts[0]).toContain('name="notes"');
    expect(state.drafts[0]).toContain('- A gold medal win is unconfirmed - no source lists it - no source found.');
    // The writeup those findings were raised against travels with them, sent the
    // way the check sends the draft it judges, so the re-draft takes the flagged
    // claims out of that text instead of drafting the film over again. It is the
    // draft the check read, which is what the box still held when the button was
    // pressed, not the re-draft that came back.
    expect(state.drafts[0]).toContain('name="writeup"');
    expect(state.drafts[0]).toContain(DRAFT);
    expect(state.drafts[0]).not.toContain(REDRAFT);

    // A clean report reads as its own state, and the button comes back either way.
    state.report = 'No factual problems found.';
    state.borrowings = [];
    await btn.click();
    await expect(panel).toHaveClass(/is-clean/);
    await expect(report).toHaveText('No factual problems found.');
    // And the warning from the last report goes with it rather than sitting
    // under a clean answer.
    await expect(borrowed).toBeHidden();
    // Nothing to hand back either, so the re-draft goes with the findings. The
    // box still holds the re-draft itself, which no check has written to.
    await expect(redo).toBeHidden();
    await expect(box).toHaveValue(REDRAFT);
    await expect(btn).toBeEnabled();
    expect(state.posts).toHaveLength(2);

    // A check that found nothing wrong may still end on the one hook it is
    // allowed to add, and the panel reads that as clean too rather than
    // dressing a fact worth building on as a problem. Whitespace is
    // normalized by the assertion, so the line break shows up as a space.
    state.report =
      'No factual problems found.\n\nHook: made as a pilot for a series that never got picked up.';
    await btn.click();
    await expect(panel).toHaveClass(/is-clean/);
    await expect(report).toHaveText(
      'No factual problems found. Hook: made as a pilot for a series that never got picked up.'
    );
    expect(state.posts).toHaveLength(3);

    // A check with no film to hang a record on sends no line back, and the panel
    // says nothing rather than leaving the last film's record standing under the
    // box, where it would read as a verdict on a draft nobody checked.
    state.checked = '';
    state.sourcesHtml = '';
    await btn.click();
    await expect(record).toBeHidden();
    await expect(sources).toBeHidden();
  });

  test('the wait is on the page while the check is out', async ({ page }) => {
    const state = {
      posts: [],
      report: 'Shot in Yugoslavia is unconfirmed - no source found.',
      delayMs: 2_000,
    };
    await answerChecks(page, state);
    await signIn(page);
    await page.goto(`/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=${film.id}`, {
      waitUntil: 'domcontentloaded',
    });

    const btn = page.locator('#abh_fact_check');
    const wait = page.locator('#abh_fact_check_wait');
    const clock = page.locator('#abh_fact_check_clock');
    const report = page.locator('#abh_fact_check_report');
    const box = page.locator('#abh_writeup');

    // Nothing about the wait is on the page before a check is out.
    await expect(wait).toBeHidden();
    await expect(clock).toHaveText('0:00');

    await box.fill(DRAFT);
    await btn.click();

    // The answer is one blocking request, so there is no percentage to show.
    // The page says the check is alive and counts the seconds instead, and the
    // button stays out of reach until the answer lands.
    await expect(wait).toBeVisible();
    // Visible and on the screen: the panel brings itself into view, because it
    // sits under the writeup box and the clock is no use off screen.
    await expect(wait).toBeInViewport();
    await expect(clock).toHaveText(/^0:0\d$/);
    await expect(report).toHaveText(/^Checking the draft against the web with DeepSeek/);
    await expect(btn).toBeDisabled();

    // The answer lands, and the wait and its clock go with it.
    await expect(report).toHaveText(state.report);
    await expect(wait).toBeHidden();
    await expect(btn).toBeEnabled();
    expect(state.posts).toHaveLength(1);
  });
  test('the movie editor checks the writeup in place', async ({ page }) => {
    const state = {
      posts: [],
      report: '- Shot in Yugoslavia is unconfirmed - no source lists the location - no source found.',
      checked: CHECKED,
      sourcesHtml: SOURCES,
      borrowings: [
        {
          source: 'the TMDB synopsis',
          words: 14,
          text: 'a gymnast travels to Parmistan to take part in a contest called the Game',
        },
      ],
    };
    await answerChecks(page, state);
    await signIn(page);
    await page.goto(`/wp-admin/post.php?post=${film.id}&action=edit&abh_page=1`, {
      waitUntil: 'domcontentloaded',
    });

    const btn = page.locator('#abh_editorial_fact_check');
    const panel = page.locator('#abh_editorial_fact_check_box');
    const report = page.locator('#abh_editorial_fact_check_report');
    const box = page.locator('#abh_editorial_text');
    const sources = page.locator('#abh_editorial_sources');
    await expect(btn).toBeVisible();
    await expect(panel).toBeHidden();
    // The film has no receipt on file until a check runs.
    await expect(sources).toBeHidden();

    await box.fill('');
    await btn.click();
    await expect(panel).toHaveClass(/is-error/);
    await expect(report).toHaveText('Draft or paste a writeup first, then check it.');
    expect(state.posts).toHaveLength(0);

    await box.fill(DRAFT);
    await btn.click();
    await expect(report).toHaveText(state.report);
    await expect(panel).toBeInViewport();
    // The same call-out as Compose: this screen can reach more roles, and the
    // report from here can be pasted into the post just as easily.
    const borrowed = page.locator('#abh_editorial_fact_check_borrowed');
    await expect(borrowed).toBeVisible();
    await expect(borrowed).toContainText('the TMDB synopsis');
    await expect(borrowed).toContainText(state.borrowings[0].text);
    await expect(box).toHaveValue(DRAFT);
    await expect(btn).toBeEnabled();
    expect(state.posts).toHaveLength(1);
    expect(state.posts[0]).toContain(DRAFT);
    // The post it is about travels with it, which is where the film facts come from.
    expect(state.posts[0]).toContain(String(film.id));

    // The same record under the same box as Compose: a writeup run over on this
    // screen is not a writeup that looks checked on the other one.
    const record = page.locator('#abh_editorial_fact_check_record');
    await expect(record).toBeVisible();
    await expect(record).toHaveText(state.checked);
    // And the same receipt under it, from the same door, with the same line
    // saying what the pages are: a writeup checked on this screen carries its
    // sources on the other one.
    await expect(sources).toBeVisible();
    await expect(sources).toContainText(
      'The 2 pages the check on 14 Oct 2026, 09:20 read with DeepSeek.'
    );
    await expect(sources).toContainText('not citations for the writeup');
    await expect(sources.locator('a')).toHaveCount(2);
    await expect(sources.locator('a').nth(1)).toHaveAttribute(
      'href',
      'https://www.imdb.com/title/tt0089243/'
    );

    // The same control as Compose, on the same handler: the findings go back to
    // the draft, the box is replaced behind a confirm, and the report that
    // judged the last writeup is retired rather than left over this one.
    const redo = page.locator('#abh_editorial_fact_check_redo');
    await expect(redo).toBeVisible();
    page.once('dialog', (dialog) => dialog.accept());
    await redo.click();
    await expect(box).toHaveValue(REDRAFT);
    await expect(report).toHaveText(
      'A new draft is in the box. That report was about the last one. Run the check again to judge this one.'
    );
    await expect(redo).toBeHidden();
    expect(state.drafts).toHaveLength(1);
    expect(state.drafts[0]).toContain('name="notes"');
    expect(state.drafts[0]).toContain(
      '- Shot in Yugoslavia is unconfirmed - no source lists the location - no source found.'
    );
    expect(state.drafts[0]).toContain('name="writeup"');
    expect(state.drafts[0]).toContain(DRAFT);
  });

  test('Draft With Fact Check runs the round on Compose', async ({ page }) => {
    const state = {
      posts: [],
      drafts: [],
      draft: DRAFT,
      redraft: REDRAFT,
      report: '- A gold medal win is unconfirmed - no source lists it - no source found.',
      checked: CHECKED,
    };
    await answerChecks(page, state);
    await signIn(page);
    await page.goto(`/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=${film.id}`, {
      waitUntil: 'domcontentloaded',
    });

    const round = page.locator('#abh_draft_check');
    const box = page.locator('#abh_writeup');
    const panel = page.locator('#abh_fact_check_box');
    const report = page.locator('#abh_fact_check_report');
    await expect(round).toBeVisible();
    await box.fill('');
    await round.click();

    // The three calls the buttons above make, in that order: a first draft, the
    // check on that draft, then the re-draft from what the check flagged.
    await expect(box).toHaveValue(REDRAFT);
    expect(state.drafts).toHaveLength(2);
    expect(state.drafts[0]).toContain('abh_claude_draft');
    expect(state.drafts[0]).not.toContain('name="notes"');
    expect(state.drafts[1]).toContain('name="notes"');
    expect(state.drafts[1]).toContain(
      '- A gold medal win is unconfirmed - no source lists it - no source found.'
    );
    // The writeup the check judged travels with the re-draft, so the flagged
    // claims come out of the draft that was read.
    expect(state.drafts[1]).toContain('name="writeup"');
    expect(state.drafts[1]).toContain(DRAFT);
    expect(state.posts).toHaveLength(1);
    expect(state.posts[0]).toContain('abh_claude_fact_check');
    // The check read the draft the round asked for, not the empty box it found.
    expect(state.posts[0]).toContain(DRAFT);

    // The report judged the draft that went away, so it is retired rather than
    // left over this one, and every button the round took out of reach is back.
    await expect(panel).toBeVisible();
    await expect(report).toHaveText(
      'A new draft is in the box. That report was about the last one. Run the check again to judge this one.'
    );
    await expect(round).toBeEnabled();
    await expect(page.locator('#abh_fact_check')).toBeEnabled();
    await expect(page.locator('#abh_claude_draft')).toBeEnabled();
  });

  test('a clean report ends the Compose round with the draft in the box', async ({ page }) => {
    const state = {
      posts: [],
      drafts: [],
      draft: DRAFT,
      redraft: REDRAFT,
      report: 'No factual problems found.',
      checked: CHECKED,
    };
    await answerChecks(page, state);
    await signIn(page);
    await page.goto(`/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=${film.id}`, {
      waitUntil: 'domcontentloaded',
    });

    const round = page.locator('#abh_draft_check');
    const box = page.locator('#abh_writeup');
    const panel = page.locator('#abh_fact_check_box');
    const report = page.locator('#abh_fact_check_report');
    await box.fill('');
    await round.click();

    // Two calls and the round is over: a re-draft with no finding in hand is a
    // second roll at a first draft, so the round does not spend on one.
    await expect(box).toHaveValue(DRAFT);
    await expect(panel).toHaveClass(/is-clean/);
    await expect(report).toHaveText('No factual problems found.');
    await expect(page.locator('#abh_claude_status')).toContainText(
      'The draft is in the box and the check flagged nothing to correct.'
    );
    expect(state.drafts).toHaveLength(1);
    expect(state.posts).toHaveLength(1);
    await expect(round).toBeEnabled();
  });

  test('the movie editor runs the round in place', async ({ page }) => {
    const state = {
      posts: [],
      drafts: [],
      draft: DRAFT,
      redraft: REDRAFT,
      report: '- Shot in Yugoslavia is unconfirmed - no source lists the location - no source found.',
      checked: CHECKED,
    };
    await answerChecks(page, state);
    await signIn(page);
    await page.goto(`/wp-admin/post.php?post=${film.id}&action=edit&abh_page=1`, {
      waitUntil: 'domcontentloaded',
    });

    const round = page.locator('#abh_editorial_draft_check');
    const btn = page.locator('#abh_editorial_fact_check');
    const panel = page.locator('#abh_editorial_fact_check_box');
    const report = page.locator('#abh_editorial_fact_check_report');
    const box = page.locator('#abh_editorial_text');
    await expect(round).toBeVisible();
    await expect(panel).toBeHidden();

    // The round replaces whatever is in the box, so it asks first.
    await box.fill('');
    await round.click();

    // The same three calls as Compose, against the same handler, on a screen
    // that carries the same three buttons.
    await expect(box).toHaveValue(REDRAFT);
    await expect(panel).toBeVisible();
    await expect(report).toHaveText(
      'A new draft is in the box. That report was about the last one. Run the check again to judge this one.'
    );
    expect(state.drafts).toHaveLength(2);
    expect(state.drafts[0]).not.toContain('name="notes"');
    expect(state.drafts[1]).toContain('name="notes"');
    expect(state.drafts[1]).toContain(
      '- Shot in Yugoslavia is unconfirmed - no source lists the location - no source found.'
    );
    expect(state.drafts[1]).toContain(DRAFT);
    expect(state.posts).toHaveLength(1);
    // The post it is about travels with the check, which is where the facts come from.
    expect(state.posts[0]).toContain(String(film.id));
    await expect(round).toBeEnabled();
    await expect(btn).toBeEnabled();
  });
});
