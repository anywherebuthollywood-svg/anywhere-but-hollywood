# Where a writeup's sources come from

A writeup used to be the one kind of row on this site with no record of what it
was built from. The disc editions got provenance first — provider, page URL, page
title — and the argument that made it safe was that a row's citation is checked
against a page the catalog actually returned. Writeups have the same problem in
a different place: the prose makes claims about casts, dates, locations and
money, and nothing on the film said which pages those claims were measured
against.

This records where those pages come from and where they go: the pages behind a
writeup, kept on the film, shown to staff as a receipt and published under the
writeup as a collapsed list for anyone who wants them.

**The repo and Live now carry both halves.** The deployed site publishes the
same list to visitors, as a collapsed "Sources" under the prose,
and asks the check to rank each page first-hand or second-hand by how many of the
draft's claims it carries. That work lives in three files — `claude-draft.php`,
`dark-mode.css` and `movie-page.php` — and in five commits that are merged into
`main` and tagged `live-2026-10-19`. `bin/check-live-drift.sh` reports no drift,
and the old `live-snapshot-2026-10-18` rescue branch has been retired.
`reconciling-machines.md` records the procedure.

## The check is the only surface that searches

A draft does not search. `abh_claude_message()` is called with hosted search for
two surfaces only, the disc-edition search and the fact check; a writeup draft is
written from the film's own facts, the editor's angle, and the five best-performing
Facebook writeups. There are no receipts to keep from it, and asking the draft to
cite would mean either giving it a search (a cost and voice decision nobody has
made) or asking it to name pages from memory, which is exactly the failure the
disc rows are verified against.

One thing on the drafting side does read the web, and it is a lookup rather than a
search: the film's own encyclopedia article, read once and kept on the film as
`cf_production_notes`. It reaches the draft as a record field like every other
fact, so the draft still writes from the record and still cannot cite, and the
check is shown the same field, so a claim drawn from it is held to the pages the
check reads. See *Production facts* below.

So a writeup's source record is the fact check's receipt: the pages the hosted
search returned while it read the draft.

## What is kept

On the film, three keys:

- `abh_writeup_sources` — up to 24 rows of `url`, `title`, `host`, in the order
  the provider returned them, plus the two fields the check reads off the pages:
  `primary` (the page is the record itself rather than a retelling) and `claims`
  (how many of the draft's checkable claims the page carries). The meta keeps
  every page the search returned; the list shown to staff and readers keeps only
  the rows whose `claims` count is above zero.
- `abh_writeup_sources_at` — when that check ran.
- `abh_writeup_sources_provider` — `deepseek` or `claude`.

The rows come from `abh_claude_search_sources()`, collected in
`abh_claude_message()` from both shapes the two providers speak: the hosted
search's `web_search_tool_result` block and the `citations` a text block can
carry. A row without a usable http(s) URL is dropped, a page already in the list
is not added twice, and the list stops at the cap. No list of pages is asked of
the model, because a model asked for citations writes plausible ones.

The ranking is asked for, and it is asked for about pages the search already
returned. The check is told to end its answer with a `Source support:` list, one
line a page: the page's URL, `first-hand` or `second-hand`, and the number of the
draft's checkable claims the page carries. `abh_claude_fact_check_take_support()`
cuts that list off before the report is shaped, so no editor ever sees it in the
findings box, and matches each line to a collected page by host and path: a page
the search did not return is dropped rather than turned into a row. A URL the
model rewrote (a tracking query, a fragment, a trailing slash) still finds its
page for the same reason a row's citation does.

The record replaces the previous one when a check reads any pages, and is left
alone when a check reads none: a receipt that says which check read it (the date
is the check's own) stays honest under a newer check, and an empty list is not a
record. A check with no film to hang one on — a title typed by hand in Compose —
keeps nothing.

## Production facts

The drafting prompt has no web access, so everything it draws on is the record,
and the record's only story-shaped field was the plot beats. A draft told to open
on a fact opened on the premise, which is why drafts opened on "A man who…" rather
than on anything that happened behind the camera. The fix is a field that carries
what the filmmakers did to get the film made, kept on the film and put above the
plot beats in the prompt.

Why the film's encyclopedia article rather than the IMDb trivia the desk used to
read by hand: IMDb answers this machine's requests for trivia with an empty 202,
no licensed trivia API exists anywhere (OMDb has none, the IMDb datasets are
non-commercial and carry none, and TMDB, where the record comes from, has no
trivia endpoint), and scraping it would breach the terms this site's source
register already refuses. Wikipedia is reachable through a documented API under a
licence that lets the facts be reused. Facts, not sentences: the draft rewrites
what it is told, and the check holds the rewrite to the page.

Telling the draft where to look was not enough on its own. A film whose article
has no production section leaves the credits as the only facts there are, and a
draft given those filled the hook with "A man who directed…" as readily as it had
filled it with the premise. So the shape is checked in code as well as asked for in
the prompt: a draft whose first sentence opens on an indefinite article and a
person (`abh_claude_writeup_bad_opener()`) is asked again once, with the reason,
on the same retry the banned words already use. Blood Freak is the case — one run
opened "A man eats a turkey", which is the premise, and the next "A man who
directed horror films also plays the on-screen narrator", which is a credit, and
both are the same house shape.

The API terms ask for two things this module owes it. The first is an identifying
user agent, which is `abh_production_notes_user_agent()`: a product name, a URL and
an address, the shape Wikimedia's policy asks for, and the difference between a
JSON answer and the error page a generic agent gets. The second is the link back
to the page a fact came from, which the Compose box carries under the field and
the Editorial panel carries above it. What is kept is facts; the article's prose
is CC BY-SA and no sentence of it is reused, because the draft writes its own
words from the field.

The article is found by id, not by title — `cf_imdb_id` → Wikidata `P345` → the
item's enwiki sitelink — so two documented lookups find the one article and a film
with a common title cannot resolve to a different film's page. The read takes the
Production, Development, Writing, Casting, Filming, Shooting, Music, Soundtrack
and Release sections at any depth, drops the headings and the citation markers,
joins what is left into one paragraph, and cuts it at a sentence inside a
1,200-character allowance.

"At any depth" is read as a stack rather than a line at a time: a heading opens
what sits under it until a heading at its own depth or shallower closes it, so
`=== Filming ===` inside `== Production ==` is production material and a wanted
section that keeps all of its prose in subsections is not read as empty. Blood
Freak is the case that found this — its Release section holds nothing but
`=== Home media ===`, and a line-at-a-time read gave a draft no facts at all.

Disc material is left out however it is filed: the Home media, DVD, Blu-ray, VHS
and Physical media headings, and any sentence carrying a disc, box set or home
edition, under whatever heading it appears. A writeup is told never to mention
physical media, disc labels or editions, so a disc date is not a fact a draft can
open on. Blood Freak holds three DVD dates and nothing about the production, and
the honest answer for it is an empty box: the panel says the article has nothing
about the production yet, and the fact is one staff write by hand.

Four keys, one question:

- `cf_production_notes` — the facts, and the box staff edit in Compose. It is
  the one field on the record that can open a draft on the making of the film.
- `cf_production_notes_source` — the article they were read from.
- `cf_production_notes_at` — when the read ran, stamped before the network calls
  so a source that is slow or down is not waited on again by the next draft.
- `cf_production_notes_imdb` — the id the read answered for, so a corrected IMDb
  id counts as a new question rather than being answered from the wrong article.

A film that answered is never asked again by itself, because an article's
production section does not move. A film that answered with nothing is asked again
after thirty days, in case its article grew one. A read never overwrites what it
found with nothing, so a sentence an editor wrote by hand survives a source that
has gone thin or gone away. A box an editor corrected by hand is locked by the
Compose save, and the read honours the lock: a locked box is theirs until someone
presses the button. Staff can ask again from Compose (**Read production notes**),
and **Use This Hook** puts the first fact in the Angle box on either screen,
because the angle is the one part of a request that is staff words rather than
record fields.

## The order they are shown in

`abh_writeup_sources_cited()` filters the record on the way out, in
`abh_writeup_sources_record()`, before `abh_writeup_sources_rank()` orders what
is left, so the panel and the film page read one list from one door. A page the
check found no claims on is dropped: it is provenance for the search, not a
source for the writeup. The meta still holds it, and the record keeps a `read`
count of every page it held, so the staff receipt can say the list is a subset.

The ranking is unchanged. First-hand pages lead; within each group the pages that
carried the most of the draft come first; a tie keeps the order the search
returned them in. A record stored before the ranking existed has no counts on the
record, so there is nothing to filter on and every row ties: the full list stands
and the provider's order is kept.

The count is the check's reading of the draft, not a measured share of the
published prose. A writeup is drafted from the film's own facts rather than from
the check's search, so nothing on the film can say what percentage of the text a
page supplied; the check can say which claims a page it read carries, and that is
what the order rests on. It is a desk signal, not a public one: the numbers are
never printed, and the page shows the order without claiming a share.

The staff receipt says which order it is showing (`First-hand pages come first,
then the ones that carried most of the draft.`) only when the record carries a
ranking. When rows were dropped it also says so: `The 2 pages the check found
claims on, out of the 3 it read.` The published block does not print either line:
it is still the heading and the rows.

## What a visitor sees

The film page prints the same claim-bearing rows again, under the writeup, headed
**Sources**. The block is a `<details>` with no `open` attribute
and is drawn like "More credits": closed by default, the same gold summary and
chevron, so a film page keeps its shape when a check read twenty pages.

The heading and the rows are the whole of it. How many pages a check read, how
many carried claims, the date it carries (`abh_writeup_sources_at`) and the
provider that ran it stay in the panel's receipt: the page names the list and
leaves the reading of it to whoever opens it.

Two things follow from the record being the check's receipt rather than a
citation list, and both are known:

- The report lists what was wrong or could not be confirmed, so a page in the
  list carried a claim that may have come *out* of the writeup. The heading is
  the whole of the block's claim — these are the sources for the writeup — and it
  says nothing about the prose having been checked.
- The pages are the hosted search's, not ours. We did not choose them and do not
  endorse them, and nothing in the block says they are good.

Publishing a writeup is still the film page's decision rather than this block's:
the block is rendered only where `abh_movie_editorial_html()` returned a writeup,
which is already false for a draft and for a writeup held back from visitors.

For staff, the receipt lists the same claim-bearing pages, with the check that
read them and the provider that ran it, under the line recording the check. Both
panels — the movie editor and Compose — render it from the film's record on load
and replace it from the check's response, so it is right without a reload. The
line under the heading says the list is the pages that carried the draft's
claims, not a citation for every line, and the count says how many pages the
check read behind it. One builder, `abh_writeup_sources_list()`, prints the rows
on both surfaces, so a row in the panel and a row on the page cannot drift apart.

## What would make it a citation list

Two things, neither of them fully answered:

1. A source list that stands behind the prose that stayed, not behind the
   findings. That means the check reporting what held up as well, in a shape an
   editor can review, rather than the failures-only report it is graded on. The
   ranking and the filter are steps toward it: the check now says which claims
   each page carries, that count orders the list, and a page carrying none is not
   shown. It is not the finish, because the count includes a page used only to
   rule a claim out, it is the check's reading of a draft, it is not printed, and
   a row is still not a citation for the prose.
2. A decision on which sources are ours to publish. A hosted search returns pages
   we did not choose; naming them in the body of the article would be an
   editorial endorsement, not a receipt.

The third thing this once listed — what happens when the writeup changes after
the check — is answered by the heading and by keeping the date off the page: the
block never says the prose was checked, so an edit after the check does not make
it untrue, and the date that would let a reader judge the check's age is in the
panel.

## Where it lives

- `abh_writeup_sources_record()`, `abh_writeup_sources_store()`,
  `abh_writeup_sources_note()`, `abh_writeup_sources_cited()`,
  `abh_writeup_sources_list()`, `abh_writeup_sources_markup()`,
  `abh_writeup_sources_published_html()`, `abh_writeup_sources_with_support()`
  and `abh_writeup_sources_rank()` in `wp-content/mu-plugins/abh/claude-draft.php`.
- `abh_claude_fact_check_support()` and
  `abh_claude_fact_check_take_support()` in the same file read the ranking off
  the check's answer and cut it off the report.
- The store is called from `abh_ajax_claude_fact_check()`, the only door that
  runs a check.
- `abh_movie_page_body()` in `wp-content/mu-plugins/abh/movie-page.php` appends
  the published block after the writeup, only when it has one.
- The block's rules are in the tracked Additional CSS at
  `wp-content/mu-plugins/abh/exports/additional-css.css`, sharing the "More
  credits" summary styling; the old database copy (post 7895) is no longer read,
  and the dark theme's overrides are in
  `wp-content/mu-plugins/abh/dark-mode.css`.
- The panels render `#abh_editorial_sources` (movie editor) and
  `#abh_fact_check_sources` (Compose).
- `tests/support/fact-check.php` pins the published markup, the absence of a
  dated line or a provider, and the empty cases; `tests/support/fact-check-live.php`
  pins the meta, the response and the published block against the live site;
  `tests/fact-check.spec.js` pins the panel's rendering from the response.
