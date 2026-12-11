# Anywhere But Hollywood (custom code)

Private GitLab copy of site-specific WordPress code. This is **not** a full WordPress install.

Tracked paths:

- `wp-content/mu-plugins/abh-site.php`
- `wp-content/mu-plugins/abh/` (library, movie pages, JustWatch/TMDB providers, update guards)
- `wp-content/mu-plugins/abh/exports/` (Additional CSS, Formidable view 7325, WPCode dumps)
- `docs/` (ingestion and editorial architecture decision records — no code)
- `tests/` + `playwright.config.js` (Playwright end-to-end suite; `package.json` pins `@playwright/test`)

Do not commit `wp-config.php`, Kinsta mu-plugins, uploads, or third-party plugins/themes.

## Local development

This repo lives outside the local WordPress install:

- Repo: `~/Projects/anywherebuthollywood`
- DevKinsta site: `~/DevKinsta/public/anywherebuthollywood`

Only `~/DevKinsta/public` is mounted into the containers, so the repo cannot be
symlinked into the site -- a symlink that leaves the mount dangles inside PHP.
The site's copy is real, and two readers see it rather than this repo: WordPress
loading `mu-plugins`, and `wp eval-file .../tests/support/*.php`, which is how
every PHP helper in the Playwright suite runs. After changing custom code here,
copy it across:

```sh
bin/sync-to-devkinsta.sh
```

`--dry-run` lists what differs without copying anything. `--check` copies
nothing and exits 1 when the site is stale. Set `ABH_DEVKINSTA_SITE` to target a
different local site folder.

The suite does this itself: `tests/support/devkinsta-fresh.js` runs `--check`
before every run against the local site and copies when it has to, so a run
cannot pass on code the site is not serving. `ABH_SKIP_DEVKINSTA_SYNC=1` skips
the check. The same setup also applies a pending WordPress database upgrade on
the local site. Core can update its files on its own, and until the schema
catches up every wp-admin page stops on `upgrade.php`.

The suite answers every provider call in the browser, so it needs no real key.
Drafting on the local site does: pressing **Draft One** or **Draft 7 Writeups** on
Compose sends a request, and the provider's answer is what the panel shows — a
placeholder in **Settings → ABH** answers `invalid x-api-key`, and a workspace id
that does not belong to the key answers 400, because the draft request carries
`anthropic-workspace-id` whenever one is set. The live fixtures move those slots
and put them back: each snapshots only on its first `ensure`, so a run that dies
halfway cannot record its own placeholder as the site's key, and each prints
`stale_key` when the slot it was about to open already held that placeholder —
the fingerprint of an earlier run that never reached its cleanup, and the cue to
put the site's real key back.

## Deploying to Kinsta

Live is not a copy of this repo, so deploy the file you changed rather than the
folder it lives in. The visitor half of the sources work -- `claude-draft.php`,
`dark-mode.css` and `movie-page.php` -- is committed and merged into `main`. The
latest deploy -- a film's thread now reaches the front door: a rail headed "We
have to talk…" (the ellipsis is the heading's own copy, the wrapper's quote mark
is decoration) of the newest usable comment on catalog films and on writeups with
an active thread, mixed two catalog cards to every writeup card so a page nobody
has written about is put in front of someone who might comment while the film
pages that already carry a mostly Facebook-fed conversation keep filling the
strip, a Discussion panel and a "What should people know?" composer prompt where
a published catalog film has no writeup yet, a count on every
poster in "Movies we wrote about" and in the beyond cards, the watch panel
headed "How to see <film> (year)" rather than "Where to see", a share row that
shrinks its circles to stay on one line under 768px, an emoji inside a quote
kept at the line's font size instead of being caught by the card's poster rule,
and the rail's cards narrowed to 104px under 480px so a phone shows three of
them at once instead of two, as of `live-2026-11-03-rail-phone`
-- is tagged `live-2026-11-03-discuss-rail`, and it carries the new file
`abh/discuss.php`, which the loader now requires. Since that deploy `main` has
added a "Directed by" row at the top of a film's About credits: the hero prints
the director's name with no label on it, and the credits named every other hand
on the film -- writer, producer, cinematographer, composer -- while the one the
film is usually known by went unnamed, then cut the front page's rail from
eighteen cards to twelve -- a prompt toward a thread rather than a second feed,
and the same dozen the film page's side rail already holds -- and put the thread
length on each writeup's own card in the feed, beside the date ("12 comments"),
so a film with forty answers does not read as an unanswered one while the rail
under it advertises a catalog page with one. The dozen only means something if
the strip reaches it, and it did not: the rail skips the films this feed already
shows, thirteen of the newest four hundred comments sat on those fifteen films,
and the strip came out nine cards long, so the walk now pages past that window
until it has twenty-four threads to draw on. The featured-rail deploy
remains `live-2026-11-01-featured-rail`, where What they don't want you to see
fills its four cards from the catalog and TMDB's similar and recommended titles
with the related/near scorer
the rest of the site uses, rather than leading with the film you are already on,
opens a card that has no page yet through the same ensure-movie call the header
search makes, and writes its heading and territory line into the first HTML with
a loading bar the after-paint request fills; adding an edition moved under More
editions, which a film with nothing listed does not get at all, so the guest's
invitation stays in the open there; under 768px the column order ends the page on
the rail and Featured keeps four posters across; and the same deploy brought the
watch card's own country menu and the adult-title exclusion behind the rail's
candidates, which `main` had carried past the last deploy along with
`offers.php`, `offers-admin.php`, `justwatch.php`, `library-actions.php` and
`nav.php`, so `bin/check-live-drift.sh` printed `ok no drift` after it -- is
tagged `live-2026-11-01-featured-rail`, and it carries the new file
`abh/beyond.php`, which the loader now requires; the nothing-anywhere deploy
remains `live-2026-10-31-nothing-anywhere`, where a film with nothing listed
anywhere now says so: the offers payload carries `complete`, true only when the
stored snapshot was fetched just now or is still fresh, so an empty answer can
mean "nowhere" without a failed TMDB refresh claiming it, and the film page drops
the country line and reads "No subscription, rental, or purchase options listed in
any country right now" -- that sentence said "streaming" until
`live-2026-11-02-subscription-copy`, which also changed the country version of
it, on the grounds that the watch block already heads its subscription rows
"Stream" and the sentence covers renting and buying too; the physical-media
block on the film page lists its first two editions in the open, in-print
ones first, and keeps the third onward behind More editions as of
`live-2026-11-02-two-editions`, which used to show one; that fold is only
there when a third edition or the eBay earlier-editions link is behind it, so
one or two editions stand with the toolbar in the open as of
`live-2026-11-02-fold-when-earned`; the international
watch-providers deploy remains
`live-2026-10-31-intl-watch`, where each film's TMDB watch
providers are stored per country, the watch block shows the visitor's own
country first and a dropdown lists every other territory rather than capping
them, and the same rows answer
`/wp-json/abh/v1/movies/{tmdb}/offers?country=` for the Apple TV app, and it
carries the new files `abh/offers.php` and `abh/offers-admin.php`; the
production-facts deploy remains
`live-2026-10-30-production-facts`, where a draft is told to open on what the
filmmakers did to get the film made, read from the film's own article and kept
on the film, with the disc dates that were standing in for it dropped and an
opener that still begins on "A man" or "An" asked again, and it carries the new
file `abh/production-notes.php`; the user-delete deploy
remains `live-2026-10-30-user-delete`, where deleting a member takes their
journal, likes and follows with them, so no film keeps counting a rating no page
can ever attribute; the your-rating deploy remains
`live-2026-10-28-your-rating`, where the site average no longer carries a tally
of ratings that read as a crowd and a signed-in member who rated the film reads
their own score after it instead, the library's empty states speak to a
signed-in member about the journal where a guest was told to tap "I watched
this", and the admin email confirm screen wears the login brand in both schemes,
so the screen that follows an email change is not a bare WordPress page; the
member-star-label deploy remains
`live-2026-10-28-member-stars`, where a member's row of empty stars carries the
guest row's own "Rate this film" label rather than reading as a second copy of
the average; the stars' Clear deploy remains `live-2026-10-28-clear-hover`, where
the sheet's Clear turns gold
on hover like the date Clear beside it, which it never did because the sheet's id
in its base rule beat its own bare-class hover; the catalog-search deploy remains
`live-2026-10-28-catalog-search`; the
float-and-average deploy remains `live-2026-10-28-float-and-average`; the
comment-gate deploy remains
`live-2026-10-28-comment-gate`; the library-naming deploy remains
`live-2026-10-27-library-naming`; the related-row deploy remains
`live-2026-10-26-related-row`; the account-icon deploy
remains `live-2026-10-26-account-icon`; the gold-bar deploy remains
`live-2026-10-26-gold-bar`; the correction-icon deploy
remains `live-2026-10-25-correct-icon`, the row-source deploy remains
`live-2026-10-24-disc-rows`, the header-menu deploy remains
`live-2026-10-24-header-menus`; the Sources heading deploy remains
`live-2026-10-22-sources-heading`, the physical-media row-links deploy remains
`live-2026-10-22-row-links`, the sources deploy remains
`live-2026-10-22-sources`, the watch providers and disc editions deploy remains
`live-2026-10-22`, and the 19 October sources deploy remains `live-2026-10-19`.

The film page opens on a poster-and-writing hero, and the header band that used to
paint the menu bar is left unpainted round the gold invite ring: that deploy is
`live-2026-11-02-hero-and-unpainted-band`, and the save button's move from the
right of the stars to directly beneath them is `live-2026-11-02-save-under-stars`.
Both stylesheets are requested with a
`?ver=` taken from the file's own mtime, so a deploy gives them new URLs and the
old bytes stay at the edge under the old ones — but the HTML has to be purged for
anything to ask for the new URL, which is why `additional-css.css` needs the same
purge as the pages, and why a copy taken right after the purge can still be the
old stylesheet for a moment.

Run `bin/check-live-drift.sh` before each deploy: it is the gate, not a promise
that every local change is already on Live. Deploying the folder is still unsafe:
it can overwrite files this branch does not carry. Pushing the database is worse:
it would replace Live's posts and users with the local site's, test fixtures
included.

The offers module needs no SQL step. `abh/offers.php` creates its table on the
first request after the deploy, because `abh_offers_db_version` is not set yet,
and `abh_offers_cron` then fills 40 films a day while `abh_tmdb_refresh_movie`
refreshes a film's rows whenever its TMDB data is refreshed -- so a film's
countries appear as that film is touched, not all at once. A film page that reads
"No streaming options" for a country it should have is usually a film whose rows
have not been fetched yet, not a deploy fault: ask
`/wp-json/abh/v1/movies/{tmdb}/offers?country=` for the same film and the call
fetches what is missing. A page that says "No streaming, rental, or purchase
options listed in any country right now" has been checked everywhere: the
payload's `complete` is false whenever that refresh did not happen, and the block
then keeps the visitor's own country in the sentence rather than claiming more
than it knows.

The edition-identity commit `97f146c9` and the member-collection commit
`095e1fe8` are on `main`. Collection can be switched off in Settings → ABH
without taking the catalog or per-row Correct with it.

Deleting a member now takes their trail with them. WordPress removes the
account without touching our tables, so the `deleted_user` and `wpmu_delete_user`
hooks drop that member's journal rows and viewings, their comment likes, and
their follows in both directions (clearing the cached follower lists of the
members they left behind), and recompute the average of every film they rated: a
film cannot go on counting a score no page can attribute, a comment cannot keep
a like from a reader who no longer exists, and an empty "Your rating" cannot
outlive the person who gave it. Rows stranded before those hooks existed -- or by
an account removed straight from the database -- are swept on demand, which
prints how many it deleted:

```sh
wp eval 'foreach ( array( "abh_library_delete_orphan_rows", "abh_comment_likes_delete_orphan_rows", "abh_follows_delete_orphan_rows" ) as $sweep ) { echo $sweep . ": " . $sweep() . PHP_EOL; }'
```

Check for drift before deploying. It is cheap and it moves:

```sh
ABH_SSH_PORT=<port> bin/check-live-drift.sh <user>@<host>
```

It hashes the same directories on both sides and prints files that differ, files
only here, files only there, exiting 1 on any of the three. A file that differs
is not automatically a file to overwrite; check which side is newer first.

The writeup-sources reconciliation is complete: the three server-side files are
in `origin/main`, and the deploy is tagged `live-2026-10-19`. The old rescue
branch `live-snapshot-2026-10-18` has been retired, so `origin/main` and that tag
are the single source of truth for what Live serves.

`bin/report-machine-state.sh` answers what a checkout holds: branches with no copy
on origin, commits no remote has, and each of those three files three ways —
working tree, `HEAD`, and the server's bytes. Run it on the other machine and
paste the output. A `HEAD` that matches Live means the work is committed there,
which is a different problem from work that exists only on disk, and the two need
different instructions.

The end-to-end procedure for getting that machine's work into a commit — freeze,
push, hash-gate against the server, merge, prove the tree matches, tag the deploy
— is `docs/reconciling-machines.md`.

Host, port, user and password or key come from MyKinsta's SFTP/SSH panel; nothing
about them belongs in this repo.

**Publishing or unpublishing content is not a deploy.** The blog page, the
category archives and the sitemaps read the database as they build, so drafting
the last post takes `/blog/` and its category out of both the sitemap and the
index on the next request, and publishing a post puts them back on the next one.
`bin/check-live-seo.sh` and `tests/seo.spec.js` both assert on content rather
than assuming a particular state, so neither needs editing when the blog changes
shape -- only when the rule itself changes.

```sh
scp -P <port> wp-content/mu-plugins/abh/seo.php \
  <user>@<host>:/www/<site>_<id>/public/wp-content/mu-plugins/abh/seo.php
```

Then clear Kinsta's page cache. SFTP does not purge it, and the origin goes on
serving the old HTML -- sitemaps included -- so a deploy looks like a no-op until
it does. MyKinsta's Clear cache button is the obvious way; from the site's shell,
the endpoint the go-live code already relies on works without `kinsta-mu-plugins`:

```sh
curl -H 'Host: anywherebuthollywood.com' http://127.0.0.1/kinsta-clear-cache-all
curl -H 'Host: anywherebuthollywood.com' http://127.0.0.1/kinsta-clear-cache-cdn
```

Run both: the first clears the page cache, and the second is what moves the edge
off its old HTML. Give it a few seconds. A read taken immediately after the purge
can still be a `HIT` on the old bytes; `x-kinsta-cache: MISS` on the next one
means it took. Kinsta also bypasses the cache for URLs carrying a query string, so
`?nc=1` shows the origin's current answer while a purge is pending. There are two
layers, not one: Kinsta's page cache and Kinsta CDN on Cloudflare
(`ki-cf-cache-status`, with HTML at `s-maxage=86400`). The edge can serve the old
copy until the CDN purge lands, so re-read before re-deploying. The cache is
keyed by scheme as well as host, so an `http://` copy can outlive the purge and
make a working redirect look broken -- test the scheme on a URL with a query
string before believing it. Then check what a crawler gets -- it takes a host and
exits 1 while any of its thirteen claims is false:

```sh
bin/check-live-seo.sh https://anywherebuthollywood.com
```

## Running the tests

The Playwright suite lives here and is **tracked**, not ignored. It drives the
DevKinsta site at `https://anywherebuthollywood.local`. The PHP helpers in
`tests/support/` run inside the container from the site's copy, so the copy step
above is what puts them there.

```bash
npm ci
npm test                 # chromium + mobile
npm run test:chrome      # header chrome specs, chromium only
npm run test:anonymous   # guest-only specs, safe to point at staging
```

`PLAYWRIGHT_BASE_URL` overrides the default `https://anywherebuthollywood.local`.
The config ignores HTTPS errors for that cert, seeds `localStorage` `abh-theme`
(dark unless `ABH_THEME=light`), and sends `X-ABH-Playwright: 1` on every
request. That header only turns test hooks on for the local site; staging and
Live ignore it. PHP helpers still go through `docker exec … devkinsta_fpm wp
eval-file /www/kinsta/public/anywherebuthollywood/tests/support/…`, so a
second machine needs that container name and that site folder inside it (set
`ABH_DEVKINSTA_SITE` if the host path differs).

### One site, one run

The suite is `workers: 1` and `fullyParallel: false` because every spec shares
one WordPress database, one Mailhog inbox, and the same `abhplay*` users.
`tests/support/run-lock.js` refuses a second concurrent run on the same
machine (`/tmp/abh-playwright-run.lock`; `ABH_ALLOW_CONCURRENT_RUN=1`
overrides). Two machines pointed at the same DevKinsta site will still race:
member specs (`abhplay1`–`abhplay3`) and account specs (`abhplayok`,
`abhplayhold`, `abhplayreg`) `ensure` those users on start and `cleanup`
deletes them on finish, so an overlapping run loses its member mid-test.
Give the other machine its own local site, or do not overlap member/account
specs. Do not point those specs at staging or Live.

A `cleanup` that already ran leaves `abhplay1` missing until the next
`ensure`. Signup confirmation is the plugin's own `wp_mail()` record
(`verify-sent` / `verify-link`), not Mailhog: DevKinsta delivery is batched
and can lag by minutes. Password for every `abhplay*` user is
`Local-playwright-1` (`tests/support/nav.js`).

### Movie-page journal

Library click handlers bind on `DOMContentLoaded`; a click before that is
lost. Drive the poster icons from `.movie-page-hero-journal-place`, not from
`.movie-page-hero-journal`. Shelf copy ("Saw it", "In Next Up", "In Someday
Stack") is a link inside the place row.

Clicking **Saw it**, or **Loved it** when that click is what marks Saw it,
opens the inplace Add watch form
(`.journal-viewing.is-inplace .abh-library-viewing`) and leaves
`.movie-page-hero-journal-editor` hidden.
Turning Saw it off closes that form (a confirm dialog unless Next Up is
already on). `+ Add watch` is disabled while the form is open;
`startJournalWatch` in `tests/support/journal.js` reuses it. Journal JS is
printed only for a signed-in member.

An inactive Someday control is named **Someday** (class `abh-taste-someday`).
Once it is on — after the save returns, and on every later load — the
accessible name is **Remove from library** and the class is
`movie-page-hero-journal-someday`. Prefer that class plus
`.abh-icon-btn-active` over the accessible name once it is active.

Reuse `signIn` / `expectSignedIn` / `signOut` in `tests/support/nav.js` rather
than inventing header locators: desktop Sign out lives in
`details.header-library-menu` inside
`.header-account-area .header-account-menu`; a phone uses the drawer
(`#iot-menu-left a[data-abh-signout="1"]`). `.header-account-menu summary` is
not on every signed-in page.

### Signup vs sign-in

A newly created account (password register or a first-time Google login)
lands on `/`, including after the confirmation link. Signing in as an
existing member still honours `redirect_to`, so a login from a movie page
returns to that movie. Guest-library import (`localStorage`
`abh_guest_library`) can reload the front page once
`sessionStorage.abh_guest_imported` is set; wait that out before following a
confirm URL, or the import navigation interrupts the goto.

### The fact check, from both ends

`tests/fact-check.spec.js` drives both Fact Check buttons, the Re-draft button
each panel puts under a report, and the Draft With Fact Check round — a first
draft, the check on that draft, and the re-draft from what the check flagged,
sent as the three requests those buttons send — with the provider answered in
the browser, so a run spends nothing and can still reach the states that only
appear after a real reply. The handler contract behind them — the AJAX
door, the Anthropic/DeepSeek key slots, the request the provider would receive,
the film facts the check is shown (the site's own record, and the check is told
that record is not evidence — the synopsis is TMDB's and the beats are a
distillation of it, so a claim a draft shares with the record is still unchecked,
a sentence more specific than that one-line synopsis goes to a plot summary
instead, and what happens in the film is a claim whether or not it names anyone:
the scene a draft opens on and who it leaves alive at the end are the two a draft
is least likely to have checked, and the real people and events behind the film
are claims among them, the maker's own life read off his page and his own words
rather than off a scene the film invents, and so is who did what on the film,
read off the credit the page gives that department rather than off the names the
draft's sentence already has)
and the echo check on the report it hands back, the shape the report is held to
(findings, each part of a sentence judged on its own both ways, the part that
failed, the word a claim the sources do carry hangs on it that they do not, read
across the pages the check names rather than the one it had in mind, a page read
whole with its own lead against its own sections, and the clause a sentence turns
on among them, a word that narrows a record and a place a
draft moves read off the page's own words for the setting, with a shooting note
kept apart from it, a place name read off the page's own spelling with the page's
own alternates named, a word laid over a whole cast read member by member with the
member that splits it named, a rank a draft gives a character read off the page's
own words for him, a count a draft gives for a set of prizes read the same way off
the page's own list and the ceremony's own winner with it, the count of members
read apart from the count of the headings they stand under and the heading that
carries two named, a credit read slot by slot off the page's own block with the
line each person stands on named, the room a scene happens in and the trade a man
does read off the page's own words for them, an office a draft gives a man read as a
rank off the page's own words for him with the check's own sentence no place to
leave that finding and a word the pages carry not traded down for a softer one of
the check's own, a relation a draft's sentence makes between two people read off the
page's own words for the pair with the check's own softer word named as no page's,
a job's orders read apart from the hit's own count with the page's own sentence
keeping the one survivor, a verb a draft lays over a list of deeds read deed by deed with
the pages' own thefts named in its place, the purpose clause a draft hangs over
them read the same way against the page's own reason for each, a check's own count
read against its own list,
a reason a draft hangs on a deed read off the page's own reason for it with the
check's own wording named as a third no page gives and the page's own hedge read
whole before any second page's finding, a verb a draft writes read as the bound of the claim it
stands in with a hint at another word left to the words to write,
every detail in one
carried by the sources the finding names, a set a draft's own sentence gathers
read member by member and a credit line that
names two people with it, the name a draft gives that set among them, a correction
of a claim taken as that claim's finding rather than as an addition and a fact
that settles nothing or that the draft leaves out left out of the shape, with the
words to write it back and a claim about how a sentence reads out with them, and
an example among examples included, the page a fact is on
named rather than the site, by its own title and only where it carries the fact,
a reading the film supports left to the writer whether it is a degree or what the
film means by what it shows, then at most one `Hook:` line — the record's director
or a lead the draft never names, read off the draft's own text, and the part a film
is built on among those names, with what a page carries about the man behind it,
then money, distribution, awards or a near miss, an award named with the award,
the year a source gives it, the film it was won for and the page's own name for
it, a restoration or a re-release dated one step at a time, the case behind a film
read off the page that tells it when it has no page of its own, with the year of the
earlier work the page's own and no decade or country the pages do not give,
an ending read off the page's own words for it with the change read as a claim
with two sides and the page's quotation left as the quoted person's words,
a hook's prizes read one at a time off the film's own award list with the page's
own name for the festival and the prize and a nomination kept apart from a prize,
and a name the draft never mentions given with the page's own words for the part,
a hook's own name for a part read with the page's own words for the man and the
page's own order for his career, and an addition read off the page's own words
for it with the page's own cause kept, and a protocol read as the page's own words
for the device the draft rests on rather than a fact worth adding with the hook's
menu left as the menu, and a hook's own name for a prize read with the page's own
words for it,
and a draft that ends on where a film stands taking the source's own count,
stated the way a source states it rather than as a grouping the check assembled,
that is worth building on, and that a clean report is not finished without when
the record or the search holds one), the meter, and the record a finished check
leaves on the film —
is pinned by
two PHP harnesses, neither of which calls the provider:

```bash
# Offline: the handler against a stub WordPress. 558 assertions, no site.
docker run --rm -v "$PWD":/app php:7.4-cli php /app/tests/support/fact-check.php

# Live: the real site's options, AJAX door and meter, and the films the check
# wrote its record to — including one already holding a writeup, so the record's
# on-file half is read back through the real reader — put back as they were found
# before it exits. Prints ABH_JSON: for the spec above to arm and disarm.
# `ensure` also opens the drafting slot with a shape-valid local-only string, so
# the Re-draft button below and the Draft With Fact Check round are on the page
# for the spec to drive; `cleanup` puts that slot back with the rest.
docker exec -u www-data -w /www/kinsta/public/anywherebuthollywood devkinsta_fpm \
  wp --allow-root eval-file /www/kinsta/public/anywherebuthollywood/tests/support/fact-check-live.php
```

A finished check writes nothing into the writeup — that promise is why it can be
run on a draft someone is still typing — but it does leave a record on the film:
when, which provider, how many claims were flagged, which facts the check was
shown, and an md5 of the text it read. Both panels show it as one line under the
writeup box, built by `abh_claude_fact_check_note()` and sent back with the report
so neither screen has to know how it is put together. The hash is what makes the
line honest on its own: `abh_claude_fact_check_record()` re-reads the writeup
through `abh_movie_editorial()`, the same reader both panels fill their box
through, so an edit by any door — Compose, the movie editor, Facebook sync —
takes the record out of date without a flag anyone has to remember to clear. The
line itself is admin-only on purpose: a report lists the claims that were wrong
or that the search could not confirm, so the sources in it stand behind claims
that were taken *out* of the writeup. The pages that carried at least one claim
are published instead, collapsed under the writeup and headed "Sources", with
the count, the date and the provider left to the panel — see
`docs/writeup-sources.md`.

Both panels also carry a `Re-draft From Findings` button, the one control in
either of them that rewrites the writeup. It appears only when a report has a
finding in it, replaces the box behind the confirm Draft With Claude already
uses, and sends the findings back to the drafting call under `notes`, with the
writeup they were raised against under `writeup`. That writeup is what makes it a
correction rather than a second roll at a first draft: every sentence the check
did not name comes back as it went in, hand edits included, because a re-draft
asked to write a first draft again redraws the claims nobody flagged and the next
check finds more than the one before it did. The hook a check may add is
deliberately left behind: it names a fact worth building a writeup around, which
is the Angle box's job, while a finding is a claim the search would not stand
behind. So the rules a re-draft adds name the middle of a finding as the check's
reading rather than a fact from the film facts, and name the repairing move as
taking the claim out rather than holding the sentence up with another date, name,
place, or number. What comes back is read as fresh text: a sentence repaired out
of a finding can carry the check's own words for it into the writeup, which is a
claim the next check reads against the sources like any other, and a clean report
on a re-draft is where the hook has to be stated again, because answering a
re-draft retires the report that carried it. All of it is pinned offline: the
reader that pulls findings out of the report shape, the correction message byte
for byte, and the budget, which is the one a plain draft gets rather than the
wider one findings used to buy.
After a re-draft the panel retires the report that judged the writeup it just
replaced, rather than leaving it standing over a draft it never saw.

`Draft With Fact Check` stands beside those buttons on both screens, and is the
three of them in one action: a first draft, the check on that draft, and the
re-draft from what the check flagged, sent as the three requests those buttons
send, in that order, on the one nonce both calls already use. It is drawn only
where the drafting key and the check's are both set, it asks before it replaces a
writeup the way Draft With Claude asks, and it builds no request of its own: each
step is the call its own button makes, so the round cannot spend on anything the
buttons would not, and the panel that reports the steps is the panel they report
to. It stops short of spending twice on the same question — a draft that comes
back empty is not sent to the check, and a report with no finding in it ends the
round with the draft in the box, because a re-draft with nothing to correct is a
second roll at a first draft — and a failure names the step that failed and which
draft the box is holding when it stops rather than the step that came after it.

### Production facts

A draft is written from the record, and the record's only story-shaped field was
the plot beats, so a draft told to open on a fact opened on the premise. The field
that fixes that is `cf_production_notes`: what the filmmakers did to get the film
made, read once from the film's own encyclopedia article, kept on the film,
labelled `Production facts` above `Plot facts` in the drafting prompt, and the
first thing the hook rule points at. Compose carries the box the draft reads and a
**Read production notes** button to ask again; **Use This Hook** puts the first
fact in the Angle box on Compose and on the movie editor, because the angle is the
one part of a request that is staff words rather than record fields. The read runs
once and is stamped on the film either way, so a film whose article is thin costs
one lookup rather than one per draft; a film that answered with nothing is asked
again after thirty days, a read never overwrites what it found with nothing, and a
box whose field an editor corrected is locked, so the automatic read leaves it
alone until someone presses the button. IMDb trivia — where the desk used to find
this by hand — cannot be automated, and `docs/writeup-sources.md` records what was
probed and why the article is the source.

A section about discs is not production material, so home media, DVD, Blu-ray, VHS,
LaserDisc and box-set material is dropped wherever it sits — under its own heading
or as a sentence inside a wanted one — and the cap is measured after the drop. A
film whose article carries only release dates therefore reads as having no
production facts rather than handing the draft a DVD date to open on, and the hook
button is disabled instead of offering one. The opener is checked after the draft
arrives as well as asked for in the prompt: a first sentence that opens on an
indefinite article and a person — "A man who directed horror films", "A man eats a
turkey" — is the same house shape whether the person came from the credits or from
the plot, and it is asked again once on the retry the banned words already use
rather than a second call of its own.

`abh-site.php` requires `abh/production-notes.php`, so an environment that has
never carried the module has to receive it before the loader: a require that
lands ahead of its file is a fatal on every page, and the deploy script's own
safety runs the other way, since it reads the target's hashes before it writes
anything and stops on a list it cannot hash. Live took the module in an rsync of
its own, checked by `md5sum` and `php -l`, and the four changed files followed
through the script, which backed them up under
`anywherebuthollywood-holdback/live-prepush-20261030-234450`.

```bash
# Offline: the section walk, the cap, the IMDb id, the hook line, the read-once
# cache, the locked box and the AJAX door, against canned article text — no site,
# and nothing asked of Wikipedia or Wikidata. Pins the prompt wiring and both
# screens by string too. 123 assertions.
docker run --rm -v "$PWD":/app php:7.4-cli php /app/tests/support/production-notes.php

# Live: the film the two panels are driven on — a draft with an IMDb id, no notes
# and no writeup — made and taken away again, with the drafting slot opened by a
# shape-valid local-only string so the Angle box is on the page. Prints ABH_JSON:
# for tests/production-notes.spec.js.
docker exec -e ABH_TEST_ACTION=ensure \
  -w /www/kinsta/public/anywherebuthollywood devkinsta_fpm \
  wp --allow-root eval-file /www/kinsta/public/anywherebuthollywood/tests/support/production-notes-live.php
```

The spec answers the read in the browser, so it never reaches Wikipedia. It checks
that the box fills, that the source line appears with the article it came from,
that Use This Hook is disabled until there is a fact, and that the line it writes
asks before it replaces an angle already in the box.

### The disc search's AI leg

`Search Physical Media` asks the databases in their saved order and, when they come
up short, hands the film to the provider set for **that** search. `abh_physical_provider`
is an option of its own, so the disc search can run on DeepSeek while the fact check
runs on Claude or the other way round. Claude is the default: it answers with the model
this search has of its own — Haiku 4.5 unless that is changed — and its searches are
billed one apiece, six at most. DeepSeek sends its own saved model with thinking on and
ten searches, and bills nothing for the searches themselves, which is what makes a
DeepSeek disc search cost a fraction of a cent. `abh_claude_physical_ready()` reads the
key of whichever provider is set, and that key is all the button needs: **Physical Search
Fallback** is the automatic switch, so the button is live whether or not it is on. The
button, the help line under it, the status line, and what an empty answer says all name that
provider rather than Claude.

Neither harness calls a provider, and neither prints a key: the live one answers the
request itself and compares the key it carried against the slot it should have come
from. Both put back every option they moved.

The automatic side is the same provider on the same switch. **Physical Search Fallback**
gates every search the site runs on its own — the drafting path, and the daily pass below —
while the button reads the key alone, so turning the switch off takes the spending off the
clock without taking a hand-pressed search out of reach. The pass that answers this question
is `abh_physical_thin_fallback_pass()`: it reads the thin queue and
the empty queue together — a film created with two or fewer rows, and a film the
daily lookup found nothing for — asks the provider about each once, merges whatever
comes back through the catalogs' own writer, then either drops the film from both
notices or leaves it there at a truer count. A film the provider cannot fill is mailed
about once, marked on the film itself, so a catalog that really is two rows becomes a
standing notice rather than an email every morning; a queue entry someone has since
filled past two rows is dropped, and one still inside the disc window is left alone
because there is nothing to find yet. The admin can run the same pass by hand with the
**Search these now** button on either notice — four films a click, because the click
waits on the answer — or `wp abh physical-thin-search [--limit=<n>] [--id=<n>]
[--dry-run]`, which is the same code with no cap but the one asked for, and `--dry-run`
spends nothing.

```bash
# Offline: the meter, the request builder, the disc search's routing, the
# barcode a database answers for — the lookup included, with its own HTTP call
# answered from the queue — the barcode that is one product in either form, the
# box set key one box keeps across every film that holds it, the prompt that
# asks a search for the box as well as the film, the box a barcode database files under
# the product's own name, and the disc order a list reads in, against a stub
# WordPress. 468 assertions, no site.
docker run --rm -v "$PWD":/app php:7.4-cli php /app/tests/support/claude-meter.php

# Live: the real options and the real request builder, switched to each provider in
# turn with the HTTP call answered here, so the door the call reaches, the key, the
# model, and the search budget are read back from one run. Prints ABH_JSON: for
# `tests/physical.spec.js` to assert against.
docker exec -e ABH_TEST_ACTION=search-provider \
  -u www-data -w /www/kinsta/public/anywherebuthollywood devkinsta_fpm \
  wp --allow-root eval-file /www/kinsta/public/anywherebuthollywood/tests/support/physical.php

# Live: the daily fallback for thin films — which queues it reads, what it files, who
# is mailed, and which provider and key the request carries — with DeepSeek answered
# here. Prints ABH_JSON: for `tests/physical.spec.js` to assert against.
docker exec -e ABH_TEST_ACTION=thin-fallback \
  -u www-data -w /www/kinsta/public/anywherebuthollywood devkinsta_fpm \
  wp --allow-root eval-file /www/kinsta/public/anywherebuthollywood/tests/support/physical.php

# Live: the barcode rule against the real catalogs — the code handed to the lookup
# itself, the database's reading of the edition leading the row that named it, and
# the row beside it, which named none, left as written. UPCitemdb is answered here,
# so nothing is spent and no key is needed. Prints ABH_JSON: for the spec above.
docker exec -e ABH_TEST_ACTION=barcode \
  -u www-data -w /www/kinsta/public/anywherebuthollywood devkinsta_fpm \
  wp --allow-root eval-file /www/kinsta/public/anywherebuthollywood/tests/support/physical.php

# Live: the order a film's disc list reads in, read back through the query the
# page prints from — newest year first, a row with no year filed at the year its
# format began (so a Blu-ray never sits behind a 1997 LaserDisc), and the format
# deciding within a year (4K, Blu-ray, DVD, VHS, Betamax, LaserDisc, other). The
# widest list it read comes back as year:format pairs. Prints ABH_JSON: for the
# spec above.
docker exec -e ABH_TEST_ACTION=release-order \
  -u www-data -w /www/kinsta/public/anywherebuthollywood devkinsta_fpm \
  wp --allow-root eval-file /www/kinsta/public/anywherebuthollywood/tests/support/physical.php

# Live: a box set as one edition on every film it holds — the row made on one
# film, shared onto a second (which had none), the "Part of …" line the second
# film's page then prints, an edit on the first reaching the second, and the
# name cleared taking the set apart without taking the rows with it. Uses a
# barcode no product has and deletes its own rows. Prints ABH_JSON: for the
# spec above.
docker exec -e ABH_TEST_ACTION=set \
  -u www-data -w /www/kinsta/public/anywherebuthollywood devkinsta_fpm \
  wp --allow-root eval-file /www/kinsta/public/anywherebuthollywood/tests/support/physical.php
```

The suite was briefly kept in a separate `anywherebuthollywood-playwright` repo
after a DevKinsta pull deleted it. That repo is retired — this is the one copy.

Additional CSS is the tracked file `wp-content/mu-plugins/abh/exports/additional-css.css`; `perf.php` prints it directly. The database copy is ignored, so edit the tracked file and deploy it rather than using the Customizer's Additional CSS panel.
