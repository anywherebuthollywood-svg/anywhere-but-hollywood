const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { openFirstWriteup } = require('./support/nav');

// The rail lives in the same request as the page it decorates, so its pools come
// from a transient; anything asserted here is what a visitor sees on a warm site.
function wpEval(code) {
  const output = execFileSync(
    'docker',
    [
      'exec',
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval',
      code,
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

function pathname(href) {
  return new URL(href, 'https://anywherebuthollywood.local').pathname;
}

async function pathsIn(scope) {
  return scope.evaluateAll((links) => links.map((link) => new URL(link.href).pathname));
}

test('the front page opens with a We have to talk rail', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  const rail = page.locator('main .abh-recent-discuss');
  await expect(rail).toBeVisible();
  await expect(rail.getByRole('heading', { name: 'We have to talk' })).toBeVisible();
  // The heading trails off, because the rail is an invitation rather than a
  // finished thought -- the wrapper's “ is decoration, the ellipsis is copy.
  await expect(rail.locator('.abh-recent-discuss-title')).toHaveText('We have to talk…');
  // The mark wears the heading's colour in both themes -- white on the dark
  // panel, the heading's slate on the cream one -- rather than the panel's gold.
  const mark = await rail.locator('.abh-recent-discuss-title').evaluate((h) => ({
    mark: getComputedStyle(h, ':before').color,
    text: getComputedStyle(h).color,
  }));
  expect(mark.mark).toBe(mark.text);

  const cards = rail.locator('.abh-recent-discuss-card');
  // Twelve cards: the rail is a prompt toward a thread, not a second feed, and
  // the film page's side rail holds the same dozen. The count is exact, not a
  // ceiling -- the rail's pool walks past the newest page of comments so that
  // the fifteen films this feed already shows cannot leave the strip short.
  expect(await cards.count()).toBe(12);
  const railPaths = await pathsIn(cards.locator('a'));
  expect(railPaths.length).toBe(12);
  await expect(cards.locator('a').first()).toHaveAttribute('href', /#comments$/);

  // The rail is a prompt for threads this feed is not already showing.
  const articlePaths = await page
    .locator('#primary article.type-movie')
    .evaluateAll((articles) =>
      articles
        .map((article) => article.querySelector('h2.entry-title a, .entry-title a, a'))
        .filter(Boolean)
        .map((link) => new URL(link.href).pathname)
    );
  for (const path of railPaths) {
    expect(articlePaths, `${path} is on the feed already`).not.toContain(path);
  }

  // The rail is a blend: catalog threads carry it and writeups sit in the gaps,
  // because a page nobody has written about only earns a second comment if the
  // first one is put in front of someone. Read it with nothing excluded, so the
  // shape is visible even on a day the homepage's own posters would fill it.
  const mix = wpEval(
    '$items=abh_recent_discussed_items(18,array()); $out=array(); foreach($items as $item){ $id=(int)$item["post_id"]; $out[]=array("path"=>wp_parse_url(get_permalink($id),PHP_URL_PATH),"catalog"=>function_exists("abh_movie_is_catalog")&&abh_movie_is_catalog($id)); } echo "\\nABH_JSON:" . wp_json_encode($out) . "\\n";'
  );
  const catalogCards = mix.filter((row) => row.catalog).length;
  const writeupCards = mix.length - catalogCards;
  if (catalogCards > 0) {
    // A catalog thread opens the rail; that card is the reason it exists.
    expect(mix[0].catalog).toBe(true);
  }
  if (catalogCards >= 3 && writeupCards >= 3) {
    // Writeups are mixed through the strip rather than parked behind the whole
    // catalog run, so a visitor scrolling the rail meets both kinds of thread.
    const firstWriteup = mix.findIndex((row) => !row.catalog);
    const lastCatalog = mix.reduce((acc, row, i) => (row.catalog ? i : acc), -1);
    expect(firstWriteup).toBeLessThan(lastCatalog);
  }
  // Two writeups may sit together; three means the catalog pool was spent by
  // the time that run started, since every earlier gap still had one to take.
  for (let i = 2; i < mix.length; i += 1) {
    if (mix[i].catalog || mix[i - 1].catalog || mix[i - 2].catalog) {
      continue;
    }
    const takenByNow = mix.slice(0, i - 2).filter((row) => row.catalog).length;
    expect(takenByNow, `writeups ran three deep at ${i - 2} with catalog threads left`).toBe(
      catalogCards
    );
  }
  for (const row of mix) {
    if (row.catalog) {
      expect(railPaths).toContain(row.path);
    }
  }
});

test('a writeup card on the feed says how long its thread is', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  const cards = page.locator('#primary article.type-movie');
  await expect(cards.first()).toBeVisible();

  const advertised = await cards.evaluateAll((articles) =>
    articles.map((article) => {
      const link = article.querySelector('h2.entry-title a, .entry-title a, a');
      const count = article.querySelector('.entry-meta .abh-entry-comments');
      return {
        id: article.id.replace('post-', ''),
        path: link ? new URL(link.href).pathname : '',
        label: count ? count.textContent.trim() : '',
      };
    })
  );

  // The date line carries the thread length, because these writeups are where
  // the conversation already happens: a 40-comment film should not read like an
  // unanswered one while the rail under it advertises 1-comment catalog pages.
  // The card's own post id is the lookup, so the test never guesses a URL.
  const truth = wpEval(
    '$ids=' +
      JSON.stringify(advertised.map((row) => row.id)) +
      '; $out=array(); foreach($ids as $id){ $out[(string)(int)$id]=(int)get_comments_number((int)$id); } echo "\\nABH_JSON:" . wp_json_encode($out) . "\\n";'
  );
  test.skip(!advertised.some((row) => truth[row.id] > 0), 'no threaded writeup on page one');

  for (const row of advertised) {
    const n = truth[row.id];
    expect(n, `${row.path} (${row.id}) did not resolve to a film`).toBeGreaterThan(-1);
    // A film nobody has answered carries no line at all, rather than "0 comments".
    expect(row.label, `${row.path} reads "${row.label}"`).toBe(
      n < 1 ? '' : n === 1 ? '1 comment' : `${n} comments`
    );
  }
});

test('page two of the feed does not repeat the rail', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/page/2/');
  await expect(page.locator('#primary article.type-movie').first()).toBeVisible();
  await expect(page.locator('.abh-recent-discuss')).toHaveCount(0);
});

test('a film page keeps its rail in the side column', { tag: '@anonymous' }, async ({ page }) => {
  await openFirstWriteup(page);
  const filmPath = pathname(page.url());
  const rail = page.locator('.movie-page-side .abh-recent-discuss');
  await expect(rail).toBeVisible();
  await expect(rail.getByRole('heading', { name: 'We have to talk' })).toBeVisible();

  const cards = rail.locator('.abh-recent-discuss-card');
  expect(await cards.count()).toBeGreaterThan(4);
  expect(await cards.count()).toBeLessThanOrEqual(12);
  await expect(cards.first()).toBeVisible();

  const railPaths = await pathsIn(cards.locator('a'));
  expect(railPaths).not.toContain(filmPath);
  // Featured movies sits directly above the rail; the same poster twice reads
  // as a bug, so the two lists never overlap.
  const featuredPaths = await pathsIn(page.locator('.abh-more-like-card a'));
  for (const path of railPaths) {
    expect(featuredPaths, `${path} is featured already`).not.toContain(path);
  }

  // The side column spaces its panels with one gap; a margin on the rail would
  // read as a hole above it, so the gap above the rail matches the gap above
  // the panel stacked over it.
  const gaps = await page.evaluate(() => {
    const rail = document.querySelector('.movie-page-side .abh-recent-discuss');
    const above = rail.previousElementSibling;
    const beforeAbove = above && above.previousElementSibling;
    return {
      railMarginTop: getComputedStyle(rail).marginTop,
      aboveRail: Math.round(rail.getBoundingClientRect().top - above.getBoundingClientRect().bottom),
      abovePanel: beforeAbove ? Math.round(above.getBoundingClientRect().top - beforeAbove.getBoundingClientRect().bottom) : null,
    };
  });
  expect(gaps.railMarginTop).toBe('0px');
  if (gaps.abovePanel !== null) {
    expect(gaps.aboveRail).toBe(gaps.abovePanel);
  }
});

test('a catalog film with no thread invites the first comment', { tag: '@local' }, async ({ page }) => {
  const pick = wpEval(
    '$q=new WP_Query(array("post_type"=>"movie","post_status"=>"publish","posts_per_page"=>80,"fields"=>"ids","orderby"=>"rand","no_found_rows"=>true)); $out=array(); foreach($q->posts as $id){ if(!function_exists("abh_movie_is_catalog") || !abh_movie_is_catalog($id)) continue; if(count(get_comments(array("post_id"=>$id,"status"=>"approve","number"=>0)))>0) continue; $url=get_permalink($id); $title=get_the_title($id); $wpq=new WP_Query(array("p"=>$id,"post_type"=>"movie","post_status"=>"publish")); $GLOBALS["wp_query"]=$wpq; $wpq->is_single=true; $GLOBALS["post"]=$wpq->posts[0]; setup_postdata($GLOBALS["post"]); $admins=get_users(array("role"=>"administrator","number"=>1,"fields"=>"ID")); wp_set_current_user($admins?(int)$admins[0]:0); ob_start(); comment_form(); $form=ob_get_clean(); preg_match("/id=\\"comment\\"[^>]*placeholder=\\"([^\\"]*)\\"/",$form,$m); $out=array("url"=>$url,"title"=>$title,"placeholder"=>isset($m[1])?$m[1]:""); break; } echo "\\nABH_JSON:" . wp_json_encode($out) . "\\n";'
  );
  test.skip(!pick.url, 'no published catalog film without a thread');
  await page.goto(pick.url);
  await expect(page.locator('.abh-catalog-discuss-title')).toHaveText('Discussion');
  await expect(page.locator('.abh-catalog-discuss-copy')).toHaveCount(0);
  await expect(page.locator('#comments .comment-body')).toHaveCount(0);
  // A guest gets the sign-in prompt instead of the box, so the composer prompt
  // is read off the member form the site would render for this film.
  await expect(page.locator('.abh-comment-login-copy')).toHaveText('Sign in to join the discussion.');
  expect(pick.placeholder).toBe('What should people know about this movie?');
});

test('discussion badges spell out the thread length', { tag: '@anonymous' }, async ({ page }) => {
  await openFirstWriteup(page);
  const badges = page.locator('.abh-more-like .abh-discuss-count');
  const total = await badges.count();
  test.skip(total < 1, 'no threaded neighbour on this film');
  const labels = page.locator('.abh-more-like .abh-discuss-count-label');
  await expect(labels).toHaveCount(total);
  for (let i = 0; i < total; i += 1) {
    const n = (await badges.nth(i).innerText()).trim();
    expect(n).toMatch(/^\d+$/);
    expect(Number(n)).toBeGreaterThan(0);
    // The pip itself is decoration; the spoken count rides in the link name.
    await expect(labels.nth(i)).toHaveText(n === '1' ? '1 comment' : `${n} comments`);
    await expect(labels.nth(i)).toHaveCSS('position', 'absolute');
  }
});

test('anonymous Facebook guests wear their ABHguest roster name', { tag: '@anonymous' }, async ({ page }) => {
  // A commenter whose Facebook identity never came back from the graph is stored
  // with a random-looking id, and the site used to print it as a name. Guests are
  // on the roster instead: each identity is numbered in the order it first
  // commented, so the reader meets ABHguest2363 and that guest keeps the name
  // wherever the comment turns up. This thread renders whole -- four comments and
  // a short page -- so its names can be compared with the roster one for one.
  const pick = wpEval(`
    global $wpdb;
    $rows  = $wpdb->get_results( "SELECT comment_author a, MIN(comment_ID) f FROM {$wpdb->comments} GROUP BY comment_author ORDER BY f ASC" );
    $names = array();
    $n     = 0;
    foreach ( $rows as $r ) {
      if ( ! preg_match( '/^(?:fb|fbuser|Facebook user )([a-f0-9]{8})$/i', (string) $r->a, $m ) ) {
        continue;
      }
      $n++;
      $names[ strtolower( $m[1] ) ] = sprintf( 'ABHguest%03d', $n );
    }
    $cands = $wpdb->get_results( "SELECT comment_post_ID p, COUNT(*) n FROM {$wpdb->comments} WHERE comment_approved=1 GROUP BY comment_post_ID HAVING n BETWEEN 4 AND 20 ORDER BY n ASC LIMIT 200" );
    $out   = array();
    foreach ( $cands as $c ) {
      $p = (int) $c->p;
      if ( 'movie' !== get_post_type( $p ) || 'publish' !== get_post_status( $p ) ) {
        continue;
      }
      $want = array();
      foreach ( get_comments( array( 'post_id' => $p, 'status' => 'approve', 'order' => 'ASC', 'number' => 0 ) ) as $cm ) {
        if ( ! preg_match( '/^(?:fb|fbuser|Facebook user )([a-f0-9]{8})$/i', (string) $cm->comment_author, $m ) ) {
          continue;
        }
        $want[] = $names[ strtolower( $m[1] ) ];
      }
      if ( count( $want ) < 4 ) {
        continue;
      }
      $out = array( 'path' => wp_parse_url( get_permalink( $p ), PHP_URL_PATH ), 'names' => $want );
      break;
    }
    echo PHP_EOL . 'ABH_JSON:' . wp_json_encode( $out ) . PHP_EOL;
  `);
  test.skip(!pick.path, 'no short thread with four placeholder guests');

  await page.goto(`${pick.path}#comments`);
  const shown = (await page.locator('#comments .abh-fb-author').allInnerTexts()).map((name) => name.trim());
  expect(shown.length).toBe(pick.names.length);
  expect([...shown].sort()).toEqual([...pick.names].sort());
  for (const name of shown) {
    expect(name).toMatch(/^ABHguest\d{3,}$/);
  }
  // The stored id is an identity, not a name: it should never reach the page.
  expect(shown.join(' ')).not.toMatch(/fb[0-9a-f]{8}/);
});

test('one roster identity wears one name, and the name resolves back', { tag: '@anonymous' }, async () => {
  // A name is only consistent if it resolves to the identity that authored the
  // comment: the avatar seed and the Facebook link are read back through the name
  // the page shows. All-digit hexes used to fail that trip -- PHP turns them into
  // int keys, and the reverse lookup asked is_string() for them -- so those guests
  // rendered a correct name with the wrong avatar and no link. The whole roster is
  // checked here rather than one thread, because the population is the fixture.
  const audit = wpEval(`
    $roster = abh_fb_guest_roster();
    $fail   = array();
    $digit  = 0;
    $seen   = array();
    foreach ( $roster as $hex => $position ) {
      $hex = (string) $hex;
      if ( ctype_digit( $hex ) ) {
        $digit++;
      }
      $label = abh_fb_guest_name( $hex );
      if ( isset( $seen[ $label ] ) && $seen[ $label ] !== $hex ) {
        $fail[] = 'two identities share the name ' . $label;
      }
      $seen[ $label ] = $hex;
      if ( (string) abh_fb_placeholder_author_id( $label ) !== $hex ) {
        $fail[] = 'name ' . $label . ' does not return identity ' . $hex;
      }
      if ( (string) abh_fb_placeholder_author_id( 'fb' . $hex ) !== $hex ) {
        $fail[] = 'stored id fb' . $hex . ' does not resolve';
      }
    }
    echo PHP_EOL . 'ABH_JSON:' . wp_json_encode( array(
      'roster'   => count( $roster ),
      'digit'    => $digit,
      'failures' => count( $fail ),
      'first'    => array_slice( $fail, 0, 5 ),
    ) ) . PHP_EOL;
  `);
  expect(audit.roster).toBeGreaterThan(0);
  // The all-digit identities are exactly what the int-key trap swallowed; if the
  // fixture ever stops containing one, this guard has gone quiet.
  expect(audit.digit).toBeGreaterThan(0);
  expect(audit.first).toEqual([]);
  expect(audit.failures).toBe(0);
});

test('the rail arrows walk the strip and step aside when it fits', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  const rail = page.locator('main .abh-recent-discuss');
  const list = rail.locator('.abh-recent-discuss-list');
  const prev = rail.locator('.abh-recent-discuss-prev');
  const next = rail.locator('.abh-recent-discuss-next');

  // A strip wider than the column grows both arrows, and it opens left-aligned.
  await expect(next).toBeVisible();
  await expect(prev).toBeDisabled();
  expect(await list.evaluate((el) => el.scrollLeft)).toBe(0);

  await next.click();
  await expect.poll(() => list.evaluate((el) => el.scrollLeft)).toBeGreaterThan(0);
  await expect(prev).toBeEnabled();

  // Squeezing the cards leaves nothing to scroll; the arrows have to step aside
  // rather than hover over a strip that already fits.
  await page.addStyleTag({
    content:
      '.abh-recent-discuss-list{gap:0!important}' +
      '.abh-recent-discuss-card{flex:0 0 10px!important;width:10px!important;min-width:10px!important;max-width:10px!important}',
  });
  await page.evaluate(() => window.dispatchEvent(new Event('resize')));
  // The squeeze has to actually remove the overflow, or "hidden" would prove
  // nothing about a strip that still scrolls.
  expect(await list.evaluate((el) => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(8);
  await expect(next).toBeHidden();
  await expect(prev).toBeHidden();
});

test('every card in the rail lines up its quote and count', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  const cards = page.locator('main .abh-recent-discuss .abh-recent-discuss-card');
  await expect(cards.first()).toBeVisible();

  const oneRow = async (selector) =>
    cards.locator(selector).evaluateAll((els) => [...new Set(els.map((el) => Math.round(el.getBoundingClientRect().top)))]);
  // Titles clamp to two lines and quotes to three, so every bubble starts on the
  // same line and every count sits on the same baseline instead of stair-stepping.
  expect(await oneRow('.abh-recent-discuss-quote')).toHaveLength(1);
  expect(await oneRow('.abh-recent-discuss-meta')).toHaveLength(1);

  // A quote clamped on the padded bubble lets the next line leak through the
  // bottom padding as a sliced half-line, so the clamp rides on an inner span.
  const bleed = await page.evaluate(() => {
    const bubble = document.querySelector('main .abh-recent-discuss .abh-recent-discuss-quote');
    const text = bubble.querySelector('.abh-recent-discuss-quote-text');
    const padding = parseFloat(getComputedStyle(bubble).paddingBottom);
    return Math.round(text.getBoundingClientRect().bottom - (bubble.getBoundingClientRect().bottom - padding));
  });
  expect(bleed).toBeLessThanOrEqual(0);
});

test('an emoji in a quote stays the size of the text', { tag: '@anonymous' }, async ({ page }) => {
  await page.goto('/');
  const quote = page.locator('main .abh-recent-discuss .abh-recent-discuss-quote-text').first();
  await expect(quote).toBeVisible();

  // WordPress's emoji script swaps a character in the quote for img.emoji once
  // the page is running, and the card's poster rule (width:100%) sized that
  // image like a poster -- a quote ending on an emoji printed a face the size of
  // the film's poster above it. The image is built here rather than hoped for in
  // the fixture, so the check does not depend on which comments exist.
  const emoji = await quote.evaluate((el) => {
    const img = document.createElement('img');
    img.className = 'emoji';
    img.alt = '';
    img.src = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
    el.appendChild(img);
    const rect = img.getBoundingClientRect();
    return { width: rect.width, height: rect.height, font: parseFloat(getComputedStyle(el).fontSize) };
  });
  expect(emoji.width).toBeLessThanOrEqual(emoji.font * 1.4);
  expect(emoji.height).toBeLessThanOrEqual(emoji.font * 1.4);

  // The poster above the quote keeps its own size.
  const poster = await page
    .locator('main .abh-recent-discuss .abh-recent-discuss-card img')
    .first()
    .evaluate((img) => img.getBoundingClientRect().width);
  expect(poster).toBeGreaterThan(emoji.font * 4);
});

test('a phone shows three cards of the rail at once', { tag: '@anonymous' }, async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/');
  const list = page.locator('main .abh-recent-discuss .abh-recent-discuss-list');
  await expect(list.locator('.abh-recent-discuss-card').first()).toBeVisible();

  // Two 148px posters filled the screen sideways, so the rail read as the feed
  // itself instead of a nudge toward the threads; the strip tightens until
  // three cards sit in view and the swipe is obvious.
  const fit = await list.evaluate((el) => {
    const card = el.querySelector('.abh-recent-discuss-card');
    const poster = card.querySelector('img');
    const cardBox = card.getBoundingClientRect();
    const posterBox = poster.getBoundingClientRect();
    const gap = parseFloat(getComputedStyle(el).columnGap) || 0;
    return {
      cardWidth: cardBox.width,
      perView: (el.clientWidth + gap) / (cardBox.width + gap),
      posterRatio: posterBox.height / posterBox.width,
      overflow: el.scrollWidth - el.clientWidth,
    };
  });
  expect(fit.cardWidth).toBeLessThanOrEqual(112);
  expect(fit.perView).toBeGreaterThanOrEqual(2.9);
  // A narrow card keeps the poster's 2:3 shape, and the strip still slides.
  expect(Math.abs(fit.posterRatio - 1.5)).toBeLessThan(0.05);
  expect(fit.overflow).toBeGreaterThan(0);

  // The arrows follow the shorter poster instead of floating down into the quote.
  const arrows = await page.evaluate(() => {
    const rail = document.querySelector('main .abh-recent-discuss');
    const poster = rail.querySelector('.abh-recent-discuss-card img').getBoundingClientRect();
    const next = rail.querySelector('.abh-recent-discuss-next').getBoundingClientRect();
    return Math.round(next.top + next.height / 2 - (poster.top + poster.height / 2));
  });
  expect(Math.abs(arrows)).toBeLessThanOrEqual(8);
});

test('every film counts exactly the comments its thread shows', { tag: '@local' }, () => {
  const mismatches = wpEval(
    '$bad=array(); $q=new WP_Query(array("post_type"=>"movie","post_status"=>"publish","posts_per_page"=>-1,"fields"=>"ids","no_found_rows"=>true)); foreach($q->posts as $id){ $label=(int)get_comments_number($id); $visible=get_comments(array("post_id"=>$id,"status"=>"approve","type"=>"comment","number"=>0)); $shown=count((array)apply_filters("comments_array",$visible,$id)); if($label!==$shown){ $bad[]=array("id"=>(int)$id,"title"=>get_the_title($id),"label"=>$label,"shown"=>$shown); } } echo "\\nABH_JSON:" . wp_json_encode($bad) . "\\n";'
  );
  // A film holding a page-first meta for a comment that no longer exists reports
  // one comment fewer than its thread, which is how a 41-comment film loses its
  // badge and drops out of the rail.
  expect(mismatches).toEqual([]);
});
