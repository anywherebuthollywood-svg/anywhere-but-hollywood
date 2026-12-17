const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { expectHeaderShelfLinks, expectSignedIn, mobileNav, newAbhContext, phoneHeader, signIn, signOut, PASSWORD } = require('./support/nav');

const LOGIN = 'abhtaste';
const SUPPORT = '/www/kinsta/public/anywherebuthollywood/tests/support/taste.php';

// The seeder builds the member's history out of the catalog itself: three
// films of one busy genre loved and watched (one viewing each, a private note
// on the first), a saved film, and one film seen without a heart. It also picks
// the film the ranking ought to reach — a neighbour sharing at least two genres
// with the seeds — so the assertions are about behaviour, not about a fixed id
// that a later unpublish would break.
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

function modalShelf(page) {
  return page.locator('#abh-picks-modal .abh-shelf.is-picks');
}

function modalNow(page) {
  return modalShelf(page).locator('.abh-shelf-pick.is-picks-now:not(.abh-shelf-picks-ghost)');
}

async function expectModalCarousel(page) {
  const shelf = modalShelf(page);
  await expect(shelf).toBeVisible();
  await expect(modalNow(page)).toBeVisible();
  await expect(shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost)')).toBeVisible();
  await expect(shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost)')).toBeVisible();
  await expect(modalNow(page).locator('.abh-taste-actions')).toBeVisible();
  await expect(shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost) > .abh-taste-actions')).toBeHidden();
  await expect(shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost) > .abh-taste-actions')).toBeHidden();
  const nextSyn = shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost) .abh-syn-preview');
  if (await nextSyn.count() && !mobileNav(page)) {
    await shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost) .abh-shelf-box').hover();
    await expect(nextSyn).toHaveCSS('visibility', 'hidden');
  }
}

test.describe('taste', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(90_000);

  let seed;

  test.beforeAll(() => {
    seed = wp('seed');
    if (seed.error) {
      throw new Error(seed.error);
    }
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  test('the ranking reaches a neighbour of the loved films and never carries the note', () => {
    const probe = wp('probe');

    expect(probe.error).toBeUndefined();
    expect(probe.basis).toBe('taste');
    expect(probe.count).toBeGreaterThan(0);
    expect(probe.count).toBeLessThanOrEqual(12);
    expect(probe.leak).toBe(false);
    expect(probe.off_site).toEqual([]);

    // A film that pair-relates to the seeds (and shares at least two genres)
    // must be scored. The mixed row is a short display cut — two neighbours
    // per seed — so "reached" is the scorer's list, not the twelve tiles.
    expect(seed.expected_shared_genres).toBeGreaterThanOrEqual(2);
    expect(probe.scored_ids).toContain(seed.expected_id);
    const ids = probe.items.map((item) => item.id);
    probe.library_ids.forEach((id) => {
      expect(ids).not.toContain(id);
      expect(probe.deep_ids).not.toContain(id);
    });

    // The first reason names one of the member's own interactions. A film they
    // loved is the strongest thing a shelf can say, so "loved" is the phrase the
    // top seed earns — "rated" is not in the vocabulary at all now that the site
    // has dropped star scores. Which seed lands first is the ranking's business,
    // not the test's.
    expect(probe.items[0].reason).toMatch(/^Because you (loved|watched|saved)|^Because .+ is in your library/);
    expect(probe.items[0].reasons.length).toBeGreaterThanOrEqual(1);
    expect(probe.items[0].reasons.join(' ')).not.toContain(seed.token);
    expect(probe.signals.loved).toBeGreaterThanOrEqual(3);
    expect(probe.signals.comments).toBeGreaterThanOrEqual(1);
    expect(probe.signals.notes).toBeGreaterThanOrEqual(1);

    // Signing in as this member does not make anyone else's list readable.
    expect(probe.foreign_basis).toBe('none');
    expect(probe.ms).toBeLessThan(5000);
  });

  test('watched it counts on its own, and counts more for an obscure film', () => {
    const probe = wp('probe');

    expect(probe.error).toBeUndefined();
    // Star scores are gone: the count that used to be "ratings" is the number
    // of films on the shelf with a heart, and there is no other score to read.
    expect(probe.signals.ratings).toBeUndefined();
    expect(probe.signals.loved).toBeGreaterThanOrEqual(3);

    const weights = probe.weights;

    // A wish beats a viewing. Saving a film for Someday is an active ask;
    // sitting through one they did not love still counts, just more quietly,
    // and even an obscure viewing stays below that wish.
    expect(weights.watchlist).toBeGreaterThan(weights.watched_top);
    expect(weights.watchlist).toBeLessThan(weights.loved);
    // Playing a trailer is a stronger ask than a click through, and even a
    // long watch stays quieter than putting the film on Someday.
    expect(weights.trailer).toBeGreaterThan(weights.click);
    expect(weights.trailer + weights.trailer_sec_cap).toBeLessThan(weights.watchlist);
    // And a viewing stays below a film they said they loved: seeking out a
    // film is evidence, but loving one is the member saying so outright.
    expect(weights.watched_top).toBeLessThan(weights.loved);

    // The obscurity reading, walked up the vote scale: the fewer votes a film
    // carries, the more obscure it reads and the more a viewing of it is worth.
    const ladder = weights.ladder;
    expect(ladder.length).toBeGreaterThanOrEqual(6);
    expect(ladder[0].obscurity).toBe(1);
    expect(ladder[ladder.length - 1].obscurity).toBe(0);
    for (let i = 1; i < ladder.length; i += 1) {
      expect(ladder[i].votes).toBeGreaterThan(ladder[i - 1].votes);
      expect(ladder[i].obscurity).toBeLessThan(ladder[i - 1].obscurity);
      expect(ladder[i].weight).toBeLessThan(ladder[i - 1].weight);
    }
    // The obscure end is worth meaningfully more than the mainstream end — a
    // quarter again as much, not a rounding tweak.
    expect(ladder[0].weight).toBeGreaterThanOrEqual(weights.watched_base * 1.25);

    // The shelf itself: the film this member saw and did not love carries a
    // positive weight of its own, quieter than a Someday wish and well below
    // a love.
    const seen = probe.shelf.find((row) => row.id === seed.seen_only);
    expect(seen).toBeTruthy();
    expect(seen.watched).toBe(true);
    expect(seen.loved).toBe(false);
    expect(seen.weight).toBeGreaterThan(0);
    expect(seen.weight).toBeLessThan(weights.watchlist);
    expect(seen.weight).toBeLessThan(weights.loved);
    // That weight is the knob at work: the base a viewing carries plus the
    // film's own share of the obscurity bonus.
    expect(seen.weight).toBeCloseTo(
      weights.watched_base + (weights.watched_top - weights.watched_base) * seen.obscurity,
      2
    );

    // Nothing outranks a love, whatever else the ranking does.
    const loved = probe.shelf.filter((row) => row.loved);
    expect(loved.length).toBeGreaterThanOrEqual(3);
    loved.forEach((row) => expect(row.weight).toBeGreaterThanOrEqual(weights.loved));
    // Every loved film here was also seen, and one film was seen with no heart
    // at all, so the shelf reports more viewings than loves.
    expect(probe.signals.watched).toBeGreaterThanOrEqual(probe.signals.loved);
    expect(probe.signals.watched).toBeGreaterThanOrEqual(4);

    // Six seats carry the row, two of them kept for Someday films. On a shelf
    // with more hearts than seats the films they asked to keep still get in —
    // otherwise a member with six loves would never seed from a wish.
    const seats = probe.seats;
    expect(seats.ids).toHaveLength(seats.seats);
    expect(seats.ids.slice(0, seats.for).sort()).toEqual([201, 202]);
    expect(seats.ids.slice(seats.for).sort()).toEqual([101, 102, 103, 104]);
    expect(new Set(seats.ids).size).toBe(seats.ids.length);

    // On this member's own shelf there is still room after the reserved
    // Someday seats, so a film seen without a heart can still seed the row.
    expect(probe.seeds).toContain(seed.seen_only);
    expect(probe.seeds.length).toBeLessThanOrEqual(seats.seats);
  });

  test('the owner sees the row on their library and no note text anywhere in the page', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?view=summary');

    const row = page.locator('.abh-taste');
    await expect(row).toBeVisible();
    await expect(row.locator('.abh-taste-title')).toHaveText('Picks for me');
    // Six tiles in the grid, with the rest of the row held in the reserve the
    // modal refills from — the reserve is part of the row's markup but is not
    // part of what the page shows.
    await expect(row.locator('.abh-taste-grid .abh-taste-tile')).toHaveCount(6);
    await expect(row.locator('.abh-taste-reserve')).toBeHidden();
    // Saving is one control with one stack behind it: the bookmark puts the
    // pick in the Someday Stack. The ✕ that clears a pick sits first in the
    // row, so the four slots read clear, save, watched it, loved it.
    const firstTile = row.locator('.abh-taste-tile').first();
    const canHover = await firstTile.evaluate(() => window.matchMedia('(hover: hover)').matches);
    if (canHover) {
      await firstTile.hover();
    } else {
      // A coarse pointer reveals the listing cue on the first tap.
      await firstTile.locator('a.poster-link').click({ position: { x: 36, y: 18 }, force: true });
      await expect(firstTile).toHaveClass(/is-picks-peek/);
    }
    await expect(firstTile.locator('.abh-taste-listing-cue')).toBeVisible();
    await expect(firstTile.locator('.abh-taste-photos')).toBeVisible();
    const controls = firstTile.locator('.abh-taste-actions .abh-icon-btn');
    await expect(controls).toHaveCount(4);
    await expect(controls.nth(0)).toHaveAttribute('aria-label', 'Dismiss');
    await expect(controls.nth(1)).toHaveAttribute('aria-label', 'Someday Stack');
    // Next Up is a queue the member orders by hand, so a pick never claims a
    // seat in it: the row offers no such control and no menu to open.
    await expect(row.getByRole('button', { name: 'Next Up', exact: true })).toHaveCount(0);
    await expect(row.locator('.abh-taste-save-menu, .abh-taste-savecombo')).toHaveCount(0);
    await expect(row.getByRole('button', { name: 'Saw it', exact: true }).first()).toBeVisible();
    await expect(row.getByRole('button', { name: 'Saw it, loved it!', exact: true }).first()).toBeVisible();
    // A pick is not in the library yet, so there is nothing to un-watch or
    // un-love: those actions belong to the shelves, not to the row.
    await expect(row.getByRole('button', { name: 'Mark unwatched', exact: true })).toHaveCount(0);
    await expect(row.getByRole('button', { name: 'Stop loving it', exact: true })).toHaveCount(0);
    await expect(row.getByRole('button', { name: 'Dismiss' }).first()).toBeVisible();
    await expect(row.locator('.abh-taste-reason').first()).toContainText('Because you');
    const because = row.locator('.abh-taste-reason-film').first();
    await expect(because).toHaveAttribute('href', /\/movie\//);
    const pickHref = await row.locator('.abh-taste-name').first().getAttribute('href');
    const becauseHref = await because.getAttribute('href');
    expect(becauseHref).not.toBe(pickHref);
    // Every tile is a way into the catalog, and the row is built from the
    // member's own history without ever quoting a note: the lede that used to
    // say so is gone from the markup, so the token check below carries the
    // promise on its own.
    await expect(row.locator('.abh-taste-grid .abh-taste-name[href*="/movie/"]')).toHaveCount(6);

    expect(await page.content()).not.toContain(seed.token);
    await signOut(page);
  });

  test('a pick trailer plays in a modal', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?view=summary');

    const tile = page.locator('.abh-taste-grid .abh-taste-tile').filter({ has: page.locator('.abh-taste-trailer') }).first();
    await expect(tile).toHaveCount(1);
    const play = tile.locator('.abh-taste-trailer');
    if (!phoneHeader(page)) {
      await tile.hover();
      await expect(play).toBeVisible();
    }
    const key = await play.getAttribute('data-trailer');
    expect(key).toBeTruthy();

    await play.evaluate((el) => el.click());
    const lightbox = page.locator('#abh-trailer-lightbox');
    await expect(lightbox).toBeVisible();
    const frame = lightbox.locator('iframe.movie-trailer-frame');
    await expect(frame).toHaveCount(1);
    await expect(frame).toHaveAttribute('src', new RegExp(`youtube-nocookie\\.com/embed/${key}`));
    await page.keyboard.press('Escape');
    await expect(lightbox).toBeHidden();

    await page.evaluate(() => window.abhOpenPicksModal());
    const modal = page.locator('#abh-picks-modal');
    await expect(modal).toBeVisible();
    await expectModalCarousel(page);
    const modalNowTape = modalNow(page);
    await modalNowTape.locator('.abh-shelf-box').hover();
    const modalPlay = modalNowTape.locator('.abh-taste-trailer');
    if (await modalPlay.count()) {
      await expect(modalPlay).toBeVisible();
      const modalKey = await modalPlay.getAttribute('data-trailer');
      await modalPlay.click({ force: true });
      await expect(modal.locator('.abh-picks-trailer iframe')).toBeVisible();
      await expect(modal.locator('.abh-picks-trailer iframe')).toHaveAttribute(
        'src',
        new RegExp(`youtube-nocookie\\.com/embed/${modalKey}`)
      );
      await expect(lightbox).toBeHidden();
      await modal.locator('.abh-picks-trailer-close').evaluate((el) => el.click());
      await expect(modal.locator('.abh-picks-trailer iframe')).toHaveCount(0);
    }
    await expect(modal).toBeVisible();
  });

  test('a visitor to the same profile sees the profile but not the row', async ({ browser }, testInfo) => {
    const context = await newAbhContext(browser, testInfo);
    const page = await context.newPage();
    await page.goto(seed.profile);

    await expect(page.locator('.abh-profile-name')).toBeVisible();
    await expect(page.locator('.abh-taste')).toHaveCount(0);
    expect(await page.content()).not.toContain(seed.token);
    await context.close();
  });

  test('a film without a writeup can be recommended, a writeup wins a tie, and a draft stays shut', async ({ page }) => {
    // Created here rather than in beforeAll so the earlier assertions run
    // against the member's real history, without fixture films in the pool.
    const fixture = wp('fixtures');
    expect(fixture.error).toBeUndefined();

    const probe = wp('probe');
    expect(probe.error).toBeUndefined();
    expect(probe.catalog).toBeTruthy();
    const catalog = probe.catalog;

    // The neighbour has no writeup at all, and the ranking still reaches it.
    // The twelve tiles are a flavour mix on top of that ranking, so a catalog
    // film can lose a seat and still count as reached.
    expect(catalog.catalog_writeup).toBe(false);
    expect(catalog.catalog_rank).toBeGreaterThanOrEqual(0);

    // Its page opens like any other film page — the promise the pool keeps.
    const response = await page.goto(catalog.catalog_url);
    expect(response.status()).toBe(200);
    await expect(page.locator('h1.entry-title')).toContainText(catalog.catalog_title);

    // Two films with identical fingerprints, one carrying a writeup: the scores
    // are the same and the writeup comes first instead of the tie going to id.
    expect(catalog.written_writeup).toBe(true);
    expect(catalog.bare_writeup).toBe(false);
    expect(catalog.written_rank).toBeGreaterThanOrEqual(0);
    expect(catalog.bare_rank).toBeGreaterThanOrEqual(0);
    expect(catalog.written_rank).toBeLessThan(catalog.bare_rank);
    expect(catalog.tie).toBe('written');

    // A film whose writeup is still a draft is recommended by its catalog page,
    // not by prose: the payload says there is no writeup to read, the link is
    // the bare permalink, and the draft text reaches neither the payload nor
    // the page a visitor lands on.
    expect(catalog.draft_writeup).toBe(false);
    expect(catalog.draft_rank).toBeGreaterThanOrEqual(0);
    expect(catalog.draft_leak).toBe(false);
    expect(catalog.draft_url).not.toContain('abh_preview');

    const draftResponse = await page.goto(catalog.draft_url);
    expect(draftResponse.status()).toBe(200);
    await expect(page.locator('h1.entry-title')).toContainText(catalog.draft_title);
    // The catalog version, not the writeup: the draft text is not on the page.
    expect(await page.content()).not.toContain(fixture.draft_token);
  });

  test('the REST route answers the owner and refuses everyone else', async ({ page }) => {
    const anonymous = await page.request.get('/wp-json/abh/v1/taste');
    expect(anonymous.status()).toBe(401);

    await signIn(page, LOGIN, PASSWORD);
    await page.goto('/library/?view=summary');

    // Cookie auth on REST needs the wp_rest nonce; the row publishes it for the
    // owner's own page, which is the same contract a JS client uses.
    const nonce = await page.locator('.abh-taste').getAttribute('data-rest-nonce');
    expect(nonce).toBeTruthy();

    const response = await page.request.get('/wp-json/abh/v1/taste?limit=6&fresh=1', {
      headers: { 'X-WP-Nonce': nonce },
    });
    expect(response.status()).toBe(200);

    const body = await response.json();
    expect(body.basis).toBe('taste');
    expect(body.cached).toBe(false);
    expect(body.items.length).toBeGreaterThan(0);
    expect(body.items.length).toBeLessThanOrEqual(6);
    body.items.forEach((item) => {
      expect(item.url).toMatch(/\/movie\//);
      expect(item.title).not.toBe('');
      expect(item.reason).toMatch(/^Because /);
    });
    expect(JSON.stringify(body)).not.toContain(seed.token);
    await signOut(page);
  });

  test('the picks modal asks the server again instead of replaying an emptied snapshot', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await page.goto('/');

    // The modal opens from Picks for me under the homepage Next Up shelf.
    const openPicker = page.locator('[data-abh-open-picks]:visible').first();
    const open = async () => {
      if (await openPicker.count()) {
        await openPicker.click();
      } else {
        await page.evaluate(() => window.abhOpenPicksModal());
      }
      await expect(page.locator('#abh-picks-modal')).toBeVisible();
      await expect(page.locator('#abh-picks-modal .abh-picks-modal-close')).toHaveCount(1);
    };

    // A clean session makes the first open ask the server rather than replay
    // whatever this tab last had.
    await page.evaluate(() => window.sessionStorage.removeItem('abh_picks_snap_v6'));
    await open();

    await expectModalCarousel(page);

    // A row the member has picked clean is saved back to the tab's snapshot as
    // an emptied desk. Restoring that snapshot used to bind a desk with no
    // tiles, paint six placeholders and return without asking for anything, so
    // a reload left the row shimmering forever. The empty snapshot is now
    // dropped and the row comes back from the server.
    await page.locator('#abh-picks-modal .abh-picks-modal-close').click({ force: true });
    await expect(page.locator('#abh-picks-modal')).toBeHidden();
    await page.evaluate(() => {
      const html = window.sessionStorage.getItem('abh_picks_snap_v6') || '';
      const wrap = document.createElement('div');
      wrap.innerHTML = html;
      wrap.querySelectorAll('.abh-taste-tile, .abh-taste-skel').forEach((el) => el.remove());
      window.sessionStorage.setItem('abh_picks_snap_v6', wrap.innerHTML);
    });
    await page.reload();

    await open();
    await expectModalCarousel(page);
    await expect(page.locator('#abh-picks-modal .abh-taste-skel')).toHaveCount(0);
    await page.locator('#abh-picks-modal .abh-picks-modal-close').click({ force: true });
    await expect(page.locator('#abh-picks-modal')).toBeHidden();
    await signOut(page);
  });

  test('a snapshot written by the retired save button is dropped instead of replayed', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await page.goto('/library/?view=summary');

    // A clean session makes the first open ask the server, which is also what
    // writes the snapshot this test then doctors.
    await page.evaluate(() => window.sessionStorage.removeItem('abh_picks_snap_v6'));
    await page.evaluate(() => window.abhOpenPicksModal());
    await expectModalCarousel(page);
    await page.locator('#abh-picks-modal .abh-picks-modal-close').click({ force: true });
    await expect(page.locator('#abh-picks-modal')).toBeHidden();

    // The bookmark used to open a Next Up / Someday menu, and a tab that saved
    // the row back then hands that markup over as the snapshot. It carries no
    // control this script binds, so replaying it left a row that looked alive
    // and answered nothing. The save button is turned back into the retired
    // toggle here, which is the tell the restore path looks for.
    await page.evaluate(() => {
      const html = window.sessionStorage.getItem('abh_picks_snap_v6') || '';
      const wrap = document.createElement('div');
      wrap.innerHTML = html;
      wrap.querySelectorAll('.abh-taste-actions .abh-taste-someday').forEach((el) => {
        el.className = 'abh-icon-btn abh-taste-toggle';
      });
      window.sessionStorage.setItem('abh_picks_snap_v6', wrap.innerHTML);
    });
    await page.reload();

    await page.evaluate(() => window.abhOpenPicksModal());
    await expect(page.locator('#abh-picks-modal')).toBeVisible();
    // The doctored snapshot is thrown away, and the row arrives from the server
    // with the control the script knows how to wire.
    await expect(page.locator('#abh-picks-modal .abh-taste-toggle')).toHaveCount(0);
    await expectModalCarousel(page);
    await modalNow(page).locator('.abh-shelf-box').hover();
    await expect(modalNow(page).locator('.abh-taste-someday')).toBeVisible();
    await page.locator('#abh-picks-modal .abh-picks-modal-close').click({ force: true });
    await expect(page.locator('#abh-picks-modal')).toBeHidden();
    await signOut(page);
  });

  test('picks modal sits below search and Conjure, trailers play in-card', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await page.goto('/');
    await page.evaluate(() => window.abhOpenPicksModal());
    const picksCard = page.locator('#abh-picks-modal .abh-picks-modal-card');
    await expect(picksCard).toBeVisible();
    await expectModalCarousel(page);
    const search = page.locator('.header-library-invite-search');
    const conjureDock = page.locator('#abh-conjure-dock');
    await expect(search).toBeVisible();
    await expect(conjureDock).toBeVisible();
    const searchBox = await search.boundingBox();
    const cardBox = await picksCard.boundingBox();
    expect(searchBox).toBeTruthy();
    expect(cardBox).toBeTruthy();
    expect(searchBox.y + searchBox.height).toBeLessThan(cardBox.y + 12);
    expect(cardBox.height).toBeLessThan(680);
    await modalNow(page).locator('.abh-shelf-box').hover();
    await expect(modalNow(page).locator('.abh-taste-actions')).toBeVisible();

    const play = modalNow(page).locator('.abh-taste-trailer');
    if (await play.count()) {
      await play.click();
      await expect(page.locator('#abh-picks-modal .abh-picks-trailer iframe')).toBeVisible();
      await expect(page.locator('#abh-trailer-lightbox')).toBeHidden();
      await page.locator('#abh-picks-modal .abh-picks-trailer-close').evaluate((el) => el.click());
      await expect(page.locator('#abh-picks-modal .abh-picks-trailer iframe')).toHaveCount(0);
    }
    await page.locator('#abh-picks-modal .abh-picks-modal-close').click({ force: true });
    await signOut(page);
  });

  test('a click outside the picks card closes it, including Conjure', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await page.goto('/');
    await page.evaluate(() => window.abhOpenPicksModal());
    const modal = page.locator('#abh-picks-modal');
    await expect(modal).toBeVisible();
    await expectModalCarousel(page);

    await page.locator('#abh-picks-modal .abh-picks-modal-card').click({ position: { x: 24, y: 24 } });
    await expect(modal).toBeVisible();

    if (!mobileNav(page)) {
      const dim = await page.evaluate(() => {
        const card = document.querySelector('#abh-picks-modal .abh-picks-modal-card');
        const box = card.getBoundingClientRect();
        return { x: Math.max(12, box.left - 28), y: box.top + Math.min(80, box.height / 2) };
      });
      await page.mouse.click(dim.x, dim.y);
      await expect(modal).toBeHidden();

      await page.evaluate(() => window.abhOpenPicksModal());
      await expect(modal).toBeVisible();
    }
    await page.locator('#abh-conjure-dock .abh-conjure-dock-open').click();
    await expect(modal).toBeHidden();
    await expect(page.locator('#abh-conjure-modal')).toBeVisible();
    await page.locator('#abh-conjure-modal .abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('the row a snapshot brings to a film page is still laid out', async ({ page }) => {
    // The row reaches the modal as markup and nothing else: the fetch no longer
    // carries a stylesheet inside its HTML, and the snapshot never had one. On a
    // page that draws no row of its own — a film page — the CSS has to come from
    // the page, or the tiles collapse to nothing and the card sits blank under
    // its title, which reads as a row that never loaded.
    await signIn(page, LOGIN, PASSWORD);
    await page.goto(seed.profile);
    await page.evaluate(() => window.abhOpenPicksModal());

    const modal = page.locator('#abh-picks-modal');
    await expectModalCarousel(page);
    const firstTile = modalNow(page);
    const film = await firstTile.locator('a.abh-shelf-cover-link, a.abh-taste-name').first().getAttribute('href');
    expect(film).toBeTruthy();
    await modal.locator('.abh-picks-modal-close').click({ force: true });
    await expect(modal).toBeHidden();

    // A film page draws no picks row of its own, so there is nothing on it to
    // inherit the row's CSS from.
    await page.goto(film);
    await expect(page.locator('.abh-taste-grid')).toHaveCount(0);
    await expectHeaderShelfLinks(page);
    await expect(page.locator('.abh-header-picks-cta')).toHaveCount(0);
    await expect(page.locator('.abh-header-conjure-cta')).toHaveCount(0);

    // Opened here, the row is the snapshot this tab saved on the profile.
    await page.evaluate(() => window.abhOpenPicksModal());
    await expect(modal).toBeVisible();
    await expectModalCarousel(page);
    let tileBox = await firstTile.boundingBox();
    expect(Math.round(tileBox.width)).toBeGreaterThan(100);
    const poster = firstTile.locator('.abh-shelf-cover-link, .abh-shelf-box').first();
    await expect(poster).toBeVisible();
    expect(Math.round((await poster.boundingBox()).height)).toBeGreaterThan(80);
    await modal.locator('.abh-picks-modal-close').click({ force: true });
    await expect(modal).toBeHidden();

    // And once more after a reload, where the snapshot is all that survives.
    await page.reload();
    await page.evaluate(() => window.abhOpenPicksModal());
    await expectModalCarousel(page);
    tileBox = await firstTile.boundingBox();
    expect(Math.round(tileBox.width)).toBeGreaterThan(100);
    // The tooltip rides the same stylesheet, and it is the piece that has no
    // fallback at all: unpositioned and at font-size:0 it never appears.
    await firstTile.locator('.abh-shelf-box').hover();
    await expect(firstTile.locator('.abh-taste-someday .abh-icon-tip').first()).toHaveCSS(
      'position',
      'absolute'
    );

    await modal.locator('.abh-picks-modal-close').click({ force: true });
    await expect(modal).toBeHidden();
    await signOut(page);
  });

  test('the picks modal still names its buttons away from the library', async ({ page }) => {
    // The circles and their tooltips are defined once, in library-actions.php,
    // but that file's footer block only prints where a writeup or library card
    // is drawn. The modal opens from the header on every page, so the row
    // carries the icon CSS with it: without it the icon still draws (the row
    // pins its own size and colour) and the tip is an unpositioned span at the
    // button's font-size:0 — no tooltip at all.
    await signIn(page, LOGIN, PASSWORD);
    await page.goto(seed.profile);
    await page.evaluate(() => window.abhOpenPicksModal());

    const modal = page.locator('#abh-picks-modal');
    await expect(modal).toBeVisible();
    await expectModalCarousel(page);
    await modalNow(page).locator('.abh-shelf-box').hover();
    const save = modalNow(page).locator('.abh-taste-someday');
    await expect(save).toBeVisible();

    await save.hover();
    const tip = save.locator('.abh-icon-tip');
    await expect(tip).toHaveText(/Someday/);
    await expect(tip).toBeVisible();
    // Placed and painted by the row's own CSS, not merely present in the DOM:
    // without it the tip is a static span at the button's font-size:0, which is
    // not a tooltip and never appears, whatever the row looks like.
    await expect(tip).toHaveCSS('position', 'absolute');
    await expect(tip).toHaveCSS('visibility', 'visible');
    await expect(tip).toHaveCSS('opacity', '1');
    expect(parseFloat(await tip.evaluate((el) => getComputedStyle(el).fontSize))).toBeGreaterThan(0);

    await modal.locator('.abh-picks-modal-close').click({ force: true });
    await expect(modal).toBeHidden();
    await signOut(page);
  });

  test('a pick whose film lost its page mints the entry on the way through', async ({ page }) => {
    // The row is cached for twelve hours, so a film trashed after it was built
    // leaves a tile pointing at a 404. Clicking that tile used to be the end of
    // the road; it now creates the catalog entry the way the header search does
    // before it navigates. The fixture hands back both halves of the markup —
    // the tile while the film is published, and the tile once it is not — so
    // the difference being asserted is the renderer's, not the harness's.
    const gone = wp('gone');
    expect(gone.error).toBeUndefined();
    expect(gone.status).toBe('trash');
    expect(gone.url).toMatch(/\/movie\//);

    // A film with a page is an ordinary link into the catalog.
    expect(gone.live_html).toContain(`href="${gone.url}"`);
    expect(gone.live_html).not.toContain('data-abh-mint');

    // A film without one asks to be minted, naming the TMDB id the search door
    // takes. The href stays put so a reader without the script still asks the
    // server for the film.
    expect(gone.dead_html).toContain(`data-abh-mint="${gone.tmdb}"`);
    expect(gone.dead_html).toContain('is-picks-gone');
    expect(gone.dead_html).toContain(`href="${gone.url}"`);

    await signIn(page, LOGIN, PASSWORD);
    await page.goto('/library/?view=summary');
    await expect(page.locator('.abh-taste')).toBeVisible();

    // The dead tile is put back beside the row: the row itself has been rebuilt
    // since the trash, so this is the tile the cache handed out before it. It
    // goes next to the grid rather than in it because the row's own pruning
    // moves a seventh tile into the hidden reserve, where it cannot be clicked.
    await page.evaluate((html) => {
      const row = document.querySelector('.abh-taste');
      const wrap = document.createElement('div');
      wrap.innerHTML = html;
      const tile = wrap.firstElementChild;
      if (row && tile) row.appendChild(tile);
    }, gone.dead_html);

    const tile = page.locator(`.abh-taste-tile.is-picks-gone:has(.poster-link[data-abh-mint="${gone.tmdb}"])`).first();
    await expect(tile).toBeVisible();
    await Promise.all([page.waitForURL(gone.url), tile.locator('.poster-link').click()]);

    // The click created the entry instead of landing on a 404: the film answers
    // at the address the tile carried, and it is published again.
    const response = await page.request.get(gone.url);
    expect(response.status()).toBe(200);
    const minted = wp('minted');
    expect(minted.status).toBe('publish');
    expect(minted.url).toBe(gone.url);
    await signOut(page);
  });

  test('the bookmark saves a pick to the Someday Stack', async ({ page }) => {
    // The row spends one slot on saving, and that save has one destination: the
    // click is the whole gesture, and the journal row it creates says Someday.
    const before = wp('shelf');
    expect(before.ok).toBe(true);

    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?view=summary');

    const row = page.locator('.abh-taste');
    await expect(row.locator('.abh-taste-grid .abh-taste-tile').first()).toBeVisible();
    const tile = row.locator('.abh-taste-grid .abh-taste-tile').first();
    const tmdb = await tile.getAttribute('data-tmdb');
    expect(tmdb).toBeTruthy();
    // A pick is not in the journal yet, or it would not be a pick.
    expect(before.rows.filter((entry) => entry.tmdb === tmdb)).toHaveLength(0);

    // The row is put in the middle of the screen first, so the sticky header
    // has nothing to cover while the bookmark is reached for.
    await row.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await tile.hover();
    const save = tile.locator('.abh-taste-actions .abh-taste-someday');
    await expect(save).toHaveAttribute('aria-label', 'Someday Stack');
    await expect(save).toBeVisible();
    // The library row drops the tile in place and writes the journal over ajax;
    // it does not reload. The store is what this test is about, and the tile
    // leaving the row is what the ✕ test below reads without a reload in the way.
    await save.click();
    await expect(row.locator(`.abh-taste-grid .abh-taste-tile[data-tmdb="${tmdb}"]`)).toHaveCount(0);

    await expect
      .poll(() => wp('shelf').rows.filter((entry) => entry.tmdb === tmdb).length, { timeout: 30_000, intervals: [1_000] })
      .toBe(1);
    const rowSaved = wp('shelf').rows.find((entry) => entry.tmdb === tmdb);
    expect(rowSaved.queued).toBe(false);
    expect(rowSaved.watched).toBe(0);

    // Reload so the next serial test starts from a server-rendered row, not
    // the in-place ajax grid this click left behind.
    await page.reload();
    await expect(row.locator('.abh-taste-grid .abh-taste-tile').first()).toBeVisible();
    await expect(row.locator(`.abh-taste-grid .abh-taste-tile[data-tmdb="${tmdb}"]`)).toHaveCount(0);
    await signOut(page);
  });

  test('the ✕ in the leftmost slot clears a pick for good', async ({ page }) => {
    // Hiding is not a save: it keeps the film out of the row until Undo. The
    // button sits in the row's first slot now, where the thumb already is,
    // instead of floating over the poster.
    const before = wp('shelf');
    expect(before.ok).toBe(true);
    expect(wp('hidden').items).toHaveLength(0);

    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?view=summary');

    const row = page.locator('.abh-taste');
    const grid = row.locator('.abh-taste-grid');
    await expect(grid.locator('.abh-taste-tile').first()).toBeVisible();
    const tile = grid.locator('.abh-taste-tile').first();
    const tmdb = await tile.getAttribute('data-tmdb');
    const movieId = Number(await tile.getAttribute('data-movie-id'));
    expect(tmdb).toBeTruthy();
    expect(movieId).toBeGreaterThan(0);

    await row.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await tile.hover();
    await tile.getByRole('button', { name: 'Dismiss', exact: true }).click();

    // The tile is gone and the row is still six: the reserve fills the seat it
    // gave up.
    await expect(grid.locator(`.abh-taste-tile[data-tmdb="${tmdb}"]`)).toHaveCount(0);
    await expect(grid.locator('.abh-taste-tile')).toHaveCount(6);

    // The ✕ writes no journal row — the film was never saved — and hides the
    // film instead.
    expect(wp('shelf').rows.filter((entry) => entry.tmdb === tmdb)).toHaveLength(0);
    await expect
      .poll(() => wp('hidden').items.filter((item) => item.movie_id === movieId).length, { timeout: 30_000, intervals: [1_000] })
      .toBe(1);

    // The row does not offer it again on the way back in unless Undo puts it
    // back. Hiding outlives the page; Undo is the way back for the last eight
    // pick actions.
    await page.goto('/library/?view=summary');
    await expect(grid.locator('.abh-taste-tile').first()).toBeVisible();
    await expect(grid.locator(`.abh-taste-tile[data-tmdb="${tmdb}"]`)).toHaveCount(0);
    const undo = row.getByRole('button', { name: 'Undo', exact: true });
    await expect(undo).toBeVisible();
    await undo.click();
    await expect(grid.locator(`.abh-taste-tile[data-tmdb="${tmdb}"]`)).toHaveCount(1);
    await signOut(page);
  });

  test('a pick saved to the Someday Stack in another tab is dropped when the row comes back', async ({
    page,
    context,
  }) => {
    // The modal replays the row this tab last saw, and that markup cannot know
    // what the journal learned since it was written: a film saved to the
    // Someday Stack from a phone, or from the second tab a member left open on
    // their desktop, is still a tile here. Replaying it used to put a film
    // already on a shelf back in front of them as a recommendation. The row now
    // names its tiles to the server before it binds them, and lets go of the
    // ones the journal holds.
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?view=summary');

    // A clean session makes the first open ask the server, which is also what
    // writes the snapshot this test then leaves behind.
    await page.evaluate(() => window.sessionStorage.removeItem('abh_picks_snap_v6'));
    await page.evaluate(() => window.abhOpenPicksModal());
    const modal = page.locator('#abh-picks-modal');
    await expectModalCarousel(page);

    const tile = modalNow(page);
    const tmdb = await tile.getAttribute('data-tmdb');
    const movieId = Number(await tile.getAttribute('data-movie-id'));
    expect(tmdb).toBeTruthy();
    expect(movieId).toBeGreaterThan(0);
    await modal.locator('.abh-picks-modal-close').click({ force: true });
    await expect(modal).toBeHidden();

    // A second tab saves that film to the Someday Stack. It saves it the way the
    // row's bookmark does, straight at the endpoint, so nothing in this tab is
    // told about the move and its snapshot stays exactly as it was written.
    const second = await context.newPage();
    await second.goto('/library/?view=summary');
    const saved = await second.evaluate(async (tmdbId) => {
      const desk = document.querySelector('.abh-mystuff-desk[data-nonce]');
      const body = new URLSearchParams();
      body.set('action', 'abh_save_library');
      body.set('nonce', desk ? desk.getAttribute('data-nonce') : '');
      body.set('tmdb_id', tmdbId);
      body.set('watched', '0');
      body.set('queued', '0');
      const response = await fetch('/wp-admin/admin-ajax.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
        body: body.toString(),
      });
      return response.json();
    }, tmdb);
    await second.close();
    expect(saved && saved.success).toBe(true);
    await expect
      .poll(() => wp('shelf').rows.filter((entry) => entry.tmdb === tmdb).length, { timeout: 30_000, intervals: [1_000] })
      .toBe(1);

    // The tab opens the row again on the snapshot it was holding, and the film
    // the journal now holds is not on it. The seat it gave up is filled, so the
    // row is still six.
    await page.evaluate(() => window.abhOpenPicksModal());
    await expect(modal).toBeVisible();
    await expect
      .poll(async () => modalShelf(page).locator(`.abh-shelf-pick[data-movie-id="${movieId}"]`).count(), { timeout: 30_000 })
      .toBe(0);
    await expect(modalNow(page)).toBeVisible();

    // And it stays gone: the snapshot written back from the checked row no
    // longer carries it either.
    await modal.locator('.abh-picks-modal-close').click({ force: true });
    await expect(modal).toBeHidden();
    await page.reload();
    await page.evaluate(() => window.abhOpenPicksModal());
    await expect(modal).toBeVisible();
    await expect(modal.locator(`.abh-shelf-pick[data-movie-id="${movieId}"]`)).toHaveCount(0);
    await modal.locator('.abh-picks-modal-close').click({ force: true });
    await expect(modal).toBeHidden();
    await signOut(page);
  });

  test('a film TMDB calls similar has to be a neighbour, and equally loved films seed in id order', () => {
    // The row is filled from the catalog first and topped up from TMDB after.
    // TMDB's "similar" is a guess, and the tile it mints wears the seed's own
    // sentence, so the find is now held to the test the catalog row uses. And a
    // shelf holds dozens of films at exactly one weight, which arsort() ordered
    // by the sort's whim on PHP 7 — a save that had nothing to do with them
    // reshuffled the six seeds, and with them every reason in the row.
    const facts = wp('backfill');

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);

    // One genre and a country in common: the catalog calls that a neighbour.
    expect(facts.shared.near.genres).toBe(1);
    expect(facts.shared.near.countries).toBe(1);
    expect(facts.relates.near).toBe(true);

    // One genre and nothing else: this is a 1991 Yugoslav comedy offered to
    // somebody who loved Waitress (2007), and no tile may claim otherwise.
    expect(facts.shared.stranger.genres).toBe(1);
    expect(facts.shared.stranger.countries).toBe(0);
    expect(facts.relates.one_genre).toBe(false);

    // Two named genres without crew is not a neighbour across sixty years:
    // Starfish (2019) must not dress Missile to the Moon (1958). A 2012
    // neighbour of the same genres still fills a thin shelf.
    expect(facts.era.old.gap).toBe(61);
    expect(facts.era.old.strict).toBe(false);
    expect(facts.era.old.loose).toBe(false);
    expect(facts.era.kin.gap).toBe(7);
    expect(facts.era.kin.loose).toBe(true);

    // Twenty loves at one weight, saved highest id first, so the order the
    // profile returns them in is the tie-break and not the save order.
    expect(facts.tied_ids).toHaveLength(20);
    expect(new Set(facts.tied_weights)).toEqual(new Set([1.5]));
    expect(facts.tied_ids).toEqual([...facts.tied_ids].sort((a, b) => a - b));
    // The lowest ids took the seats, and the same six twice.
    expect(facts.seeds).toEqual(facts.loves.slice().sort((a, b) => a - b).slice(0, 6));
    expect(facts.seeds_again).toEqual(facts.seeds);
  });

  test('a sci-fi stranger is not Because you saved a country drama', () => {
    const facts = wp('false-reason');
    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    expect(facts.genre_clash).toBe(true);
    expect(facts.pair_relates).toBe(false);
    expect(facts.loosely_relates).toBe(false);
    expect(facts.seed).toBe(0);
    expect(facts.reason).toBe('');
  });
});

test.describe('taste hub score', () => {
  test('six modest matches do not beat one strong neighbour', () => {
    const facts = wp('hub-score');

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    // Amour-shaped: a little like every seed used to sum to 60 and win.
    expect(facts.hub).toBeCloseTo(13.33, 1);
    expect(facts.spec).toBe(20);
    expect(facts.spec).toBeGreaterThan(facts.hub);
  });
});

test.describe('taste studio gate', () => {
  test('a studio homepage at ten million is Hollywood, a Focus pickup at five is not', () => {
    const facts = wp('studio-homepage');

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    // The Book of Henry shape: no major on the company line, Focus Features
    // on the URL, $10M. That is a studio picture, not an American independent.
    expect(facts.studio_major).toBe(true);
    expect(facts.studio_fits).toBe(false);
    // Wet Hot American Summer is also a Focus Features URL, at $5M.
    expect(facts.pickup_fits).toBe(true);
    // Miller's Crossing money with no studio site is still independent.
    expect(facts.indie_fits).toBe(true);
    // Sofia Coppola money with Focus Features on the company line, not the
    // URL, stays in: Focus is not itself a major.
    expect(facts.label_major).toBe(false);
    expect(facts.label_fits).toBe(true);
    // Clouds: Disney+ YA, Wayfarer on the company line, no Disney, no budget.
    expect(facts.clouds_major).toBe(true);
    expect(facts.clouds_fits).toBe(false);
    // Snow Queen: US family telefilm with a blank company line.
    expect(facts.queen_tv).toBe(true);
    expect(facts.queen_fits).toBe(false);
    // Lathe of Heaven: a PBS telefilm is not a Hallmark family picture.
    expect(facts.pbs_fits).toBe(true);
    // The Good Witch's Wonder: Hallmark Movies & Mysteries URL, blank
    // companies, Mystery/Crime so the family-telefilm rule is not the catch.
    expect(facts.witch_tv).toBe(true);
    expect(facts.witch_fits).toBe(false);
    // Real Men: Universal comedy, Martin Bregman on the company line, no
    // Universal, no budget, no homepage.
    expect(facts.bregman_major).toBe(true);
    expect(facts.bregman_fits).toBe(false);
    // ¿Quieres ser mi hijo?: MarVista / ViX rom-com, Comedy/Romance, no
    // TV Movie genre, so movie-of-the-week never sees it.
    expect(facts.marvista_tv).toBe(true);
    expect(facts.marvista_fits).toBe(false);
    // Surprised by Love: Front Street Pictures, Hallmark mill, Comedy on a
    // Romance telefilm so it is not a movie-of-the-week.
    expect(facts.front_tv).toBe(true);
    expect(facts.front_fits).toBe(false);
    // Jackass: The Lost Tapes — MTV series leftovers, no Paramount on the line.
    expect(facts.jackass_tv).toBe(true);
    expect(facts.jackass_fr).toBe(true);
    expect(facts.jackass_fits).toBe(false);
    // Sold Out: a live Q&A tape, not a picture. Call Me Lucky is a comedy
    // documentary that is not a live performance.
    expect(facts.qanda_event).toBe(true);
    expect(facts.qanda_fits).toBe(false);
    expect(facts.luck_event).toBe(false);
    expect(facts.luck_fits).toBe(true);
    // Nitro Circus: The Movie — a stunt-show tape, Arc Entertainment, no MTV.
    expect(facts.nitro_event).toBe(true);
    expect(facts.nitro_fr).toBe(true);
    expect(facts.nitro_fits).toBe(false);
    // Dirty Dancing shape: Vestron, $6M budget, $214M taken. Not a major
    // studio, still a hit, so it is not an American independent pick.
    expect(facts.hit_box).toBe(true);
    expect(facts.hit_indie).toBe(false);
    expect(facts.hit_fits).toBe(false);
    // Yo-kai Watch: Japanese Family animation from a video game. Language
    // would otherwise walk it in as world cinema.
    expect(facts.yokai_kids).toBe(true);
    expect(facts.yokai_fr).toBe(true);
    expect(facts.yokai_fits).toBe(false);
    // Center Stage: Turn It Up — Sony Stage 6, no budget, "Center Stage
    // Collection" with a subtitle instead of a II. Not an independent pick.
    expect(facts.stage6_major).toBe(true);
    expect(facts.stage6_follow).toBe(true);
    expect(facts.stage6_indie).toBe(false);
    expect(facts.stage6_fits).toBe(false);
  });
});

test.describe('picks anime tv', () => {
  test('shonen recuts, tentpoles, and The Movie side stories are not Picks', () => {
    const facts = wp('picks-anime-tv');

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    // Mt. Natagumo Arc: recut TV episodes, Compilation collection.
    expect(facts.recut_tv).toBe(true);
    expect(facts.recut_fr).toBe(true);
    expect(facts.recut_fits).toBe(false);
    // Infinity Castle: $793M, still Japanese, still a pick until the hit
    // bar matches household votes.
    expect(facts.tent_hit).toBe(true);
    expect(facts.tent_fr).toBe(true);
    expect(facts.tent_fits).toBe(false);
    // Naruto the Movie: TV-anime naming plus the household franchise list.
    expect(facts.side_tv).toBe(true);
    expect(facts.side_fr).toBe(true);
    expect(facts.side_fits).toBe(false);
    // xxxHOLiC The Movie: no collection, still a series side story.
    expect(facts.holic_tv).toBe(true);
    expect(facts.holic_fits).toBe(false);
    // An original Japanese animation with no franchise, recut, or hit still
    // belongs: language is world cinema, not a shonen dump.
    expect(facts.orig_tv).toBe(false);
    expect(facts.orig_fr).toBe(false);
    expect(facts.orig_fits).toBe(true);
    // Appleseed Alpha: Stage 6 sequel, Japanese, still a pick on language.
    expect(facts.seed_follow).toBe(true);
    expect(facts.seed_studio).toBe(true);
    expect(facts.seed_fits).toBe(false);
    // Bungo Stray Dogs: Dead Apple — TV-anime collection subtitle, no
    // "the Movie" in the title.
    expect(facts.bungo_follow).toBe(true);
    expect(facts.bungo_tv).toBe(false);
    expect(facts.bungo_fits).toBe(false);
  });
});

test.describe('picks opera', () => {
  test('a Met Opera taping is not a Pick; a narrative opera film still is', () => {
    const facts = wp('picks-opera');

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    expect(facts.met_event).toBe(true);
    expect(facts.met_indie).toBe(false);
    expect(facts.met_fits).toBe(false);
    expect(facts.film_event).toBe(false);
    expect(facts.film_fits).toBe(true);
  });
});

test.describe('picks streamer mill', () => {
  test('Netflix ACE romances and 20th Television Animation shorts are not Picks', () => {
    const facts = wp('picks-streamer');

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    // Hello, Goodbye shape: ACE Entertainment, netflix.com/title, Romance/Drama.
    expect(facts.ace_tv).toBe(true);
    expect(facts.ace_indie).toBe(false);
    expect(facts.ace_fits).toBe(false);
    // Yellow Mirror shape: Gracie Films + 20th Television Animation, 27 min,
    // Disney+ listing so the short-without-a-path gate is not the catch.
    expect(facts.yellow_tv).toBe(true);
    expect(facts.yellow_fr).toBe(true);
    expect(facts.yellow_short).toBe(true);
    expect(facts.yellow_watch).toBe(true);
    expect(facts.yellow_indie).toBe(false);
    expect(facts.yellow_fits).toBe(false);
    // A US short with a disc and no TV mill on the company line is still
    // not a Pick; a 95-minute Circle Films romance still is.
    expect(facts.short_watch).toBe(true);
    expect(facts.short_tv).toBe(false);
    expect(facts.short_indie).toBe(false);
    expect(facts.short_fits).toBe(false);
    expect(facts.indie_tv).toBe(false);
    expect(facts.indie_short).toBe(false);
    expect(facts.indie_fits).toBe(true);
  });
});

test.describe('picks reject', () => {
  test('an admin yank keeps the film out until restore', () => {
    const facts = wp('picks-reject');

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    expect(facts.before_fits).toBe(true);
    expect(facts.rejected).toBe(true);
    expect(facts.after_fits).toBe(false);
    expect(facts.line).toMatch(/tmdb=9900319/);
    expect(facts.copy_has).toBe(true);
    expect(facts.copy_after).toBe(false);
    expect(facts.triaged_out).toBe(true);
    expect(facts.restored_fits).toBe(true);
    expect(facts.still_rejected).toBe(false);
  });
});

test.describe('taste us indie mix', () => {
  test('picks mix American independents into a row of world cinema', () => {
    const facts = wp('us-indie-mix');

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    expect(facts.intl).toBeGreaterThanOrEqual(6);
    expect(facts.catalog_indie).toBeGreaterThanOrEqual(2);
    expect(facts.first6).toBeGreaterThanOrEqual(2);
    expect(facts.second6).toBeGreaterThanOrEqual(2);
    expect(facts.pin_held).toBe(true);
    expect(facts.later_indie).toBe(true);
    expect(facts.later_year).toBeGreaterThanOrEqual(2006);
  });
});
