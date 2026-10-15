const { test, expect } = require('@playwright/test');
const { PASSWORD, dismissAdminEmailConfirm, signIn: signInAs } = require('./support/nav');

const ADMIN = 'abhplayadmin';
const FILM = Number(process.env.ABH_LIVE_MOVIE || 0);

// A draft with one claim the web can only call wrong, so a real answer has
// something to report rather than coming back clean.
const DRAFT =
  'Gymkata came out in 1975 and was directed by John Carpenter. It was shot in Yugoslavia at Jadran Film, and its star was a gold medal gymnast.';

/**
 * The one check that spends money.
 *
 * Everything else about the fact check is pinned without paying: the door, the
 * key hygiene, the request body and the meter by tests/support/fact-check-live.php,
 * and both panels end to end by tests/fact-check.spec.js, which answers the
 * browser from a route and never reaches a provider. Neither of those can say
 * what a real editor sees during the one to two minutes a real search takes,
 * which is the whole point of the wait row. This spec runs the real thing.
 *
 * Off by default so the suite never bills anyone. Run it with a movie id:
 *
 *   ABH_LIVE_FACT_CHECK=1 ABH_LIVE_MOVIE=15323 npx playwright test tests/fact-check-live.spec.js --project=chromium
 *
 * It needs the site's own settings: the switch on, DeepSeek as the provider and
 * a DeepSeek key saved. It reads those and never writes them.
 */
test.describe('the fact check, paid for real', { tag: '@local' }, () => {
  test.skip(
    !process.env.ABH_LIVE_FACT_CHECK || !FILM,
    'a real check costs a fraction of a cent: set ABH_LIVE_FACT_CHECK=1 and ABH_LIVE_MOVIE=<movie id> to run it'
  );
  test.setTimeout(300_000);

  test('the wait is on the page, then the real answer lands in it', async ({ page }) => {
    await signInAs(page, ADMIN, PASSWORD, { clearCookies: true });
    await dismissAdminEmailConfirm(page);
    await page.waitForLoadState('domcontentloaded');

    await page.goto(`/wp-admin/edit.php?post_type=movie&page=abh-compose-writeup&movie=${FILM}`, {
      waitUntil: 'domcontentloaded',
    });

    const btn = page.locator('#abh_fact_check');
    const wait = page.locator('#abh_fact_check_wait');
    const clock = page.locator('#abh_fact_check_clock');
    const report = page.locator('#abh_fact_check_report');
    const box = page.locator('#abh_writeup');
    const panel = page.locator('#abh_fact_check_box');

    await expect(btn).toBeEnabled();
    await box.fill(DRAFT);
    await btn.click();

    // The state this spec exists for: the check is out and the page has to say
    // so, on the screen the button was on. No percentage is possible, so the
    // clock counts the seconds.
    await expect(wait).toBeVisible();
    await expect(wait).toBeInViewport();
    await expect(clock).toHaveText(/^0:0\d$/);
    await expect(report).toHaveText(/^Checking the draft against the web with DeepSeek/);

    // The real answer, still on a single blocking request.
    await expect(report).not.toHaveText(/^Checking the draft/, { timeout: 240_000 });
    await expect(panel).not.toHaveClass(/is-error/);
    await expect(wait).toBeHidden();
    await expect(btn).toBeEnabled();
    // The answer is under the box the draft went into, so it has to be brought
    // up: the last run of this spec rendered it below the fold, which is what
    // "the results never appeared" looked like from the editor's chair.
    await expect(panel).toBeInViewport();
    await expect(page.locator('#abh_fact_check_meta')).toContainText(
      /Checked against the web with DeepSeek in (\d+ seconds|\d+:\d\d)/
    );

    const answer = (await report.innerText()).trim();
    // eslint-disable-next-line no-console
    console.log(`live fact check answered in: ${answer}`);
    await page.screenshot({ path: '/tmp/abh-live-fact-check.png' });
    expect(answer.length).toBeGreaterThan(0);
  });
});
