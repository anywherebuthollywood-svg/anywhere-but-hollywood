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

**Live has gone past this document, and this repo has not.** The deployed site
publishes the same list to visitors, as a collapsed "Sources for this writeup"
under the prose, and asks the check to rank each page first-hand or second-hand
by how many of the draft's claims it carries. That work lives in three files —
`claude-draft.php`, `dark-mode.css` and `movie-page.php` — and in five commits on
a branch called `public-writeup-sources`, merged into one machine's local `main`
and never pushed. No ref here holds them: not `main`, not `seo-visibility`, not
any remote branch. Live was deployed from that machine, so for two days the
server and that checkout were the only copies; `live-snapshot-2026-10-18` keeps
the server's bytes so a clean checkout cannot lose them. The fix is to push those
commits, merge the branch, prove the merged tree matches the server, and delete
the snapshot — `reconciling-machines.md` is the procedure, and
`bin/report-machine-state.sh` is how a machine's account of itself is checked
before any of it happens. Until then this repo describes the staff half while the
server runs both, and deploying the folder would delete the visitor half without
an error, because the call in `movie-page.php` is guarded by `function_exists()`.
`bin/check-live-drift.sh` is how to see where things stand.

## The check is the only surface that reads the web

A draft does not search. `abh_claude_message()` is called with hosted search for
two surfaces only, the disc-edition search and the fact check; a writeup draft is
written from the film's own facts, the editor's angle, and the five best-performing
Facebook writeups. There are no receipts to keep from it, and asking the draft to
cite would mean either giving it a search (a cost and voice decision nobody has
made) or asking it to name pages from memory, which is exactly the failure the
disc rows are verified against.

So a writeup's source record is the fact check's receipt: the pages the hosted
search returned while it read the draft.

## What is kept

On the film, three keys:

- `abh_writeup_sources` — up to 24 rows of `url`, `title`, `host`, in the order
  the provider returned them, plus the two fields the check reads off the pages:
  `primary` (the page is the record itself rather than a retelling) and `claims`
  (how many of the draft's checkable claims the page carries).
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

## The order they are shown in

`abh_writeup_sources_rank()` orders the rows on the way out, in
`abh_writeup_sources_record()`, so the panel and the film page read one order
from one door. First-hand pages lead; within each group the pages that carried
the most of the draft come first; a tie keeps the order the search returned them
in. A record stored before the ranking existed has no counts on the record, so
every row ties and the provider's order stands.

The count is the check's reading of the draft, not a measured share of the
published prose. A writeup is drafted from the film's own facts rather than from
the check's search, so nothing on the film can say what percentage of the text a
page supplied; the check can say which claims a page it read carries, and that is
what the order rests on. It is a desk signal, not a public one: the numbers are
never printed, and the page shows the order without claiming a share.

The staff receipt says which order it is showing (`First-hand pages come first,
then the ones that carried most of the draft.`) only when the record carries a
ranking. The published block does not: it is still the heading and the rows.

## What a visitor sees

The film page prints the same rows again, under the writeup, headed **Sources for
this writeup**. The block is a `<details>` with no `open` attribute and is drawn
like "More credits": closed by default, the same gold summary and chevron, so a
film page keeps its shape when a check read twenty pages.

The heading and the rows are the whole of it. How many pages a check read, the
date it carries (`abh_writeup_sources_at`) and the provider that ran it stay in
the panel's receipt: the page names the list and leaves the reading of it to
whoever opens it.

Two things follow from the record being the check's receipt rather than a
citation list, and both are known:

- The report lists what was wrong or could not be confirmed, so a page in the
  list stood behind a line that may have come *out* of the writeup. The heading
  is the whole of the block's claim — these are the sources for the writeup —
  and it says nothing about the prose having been checked.
- The pages are the hosted search's, not ours. We did not choose them and do not
  endorse them, and nothing in the block says they are good.

Publishing a writeup is still the film page's decision rather than this block's:
the block is rendered only where `abh_movie_editorial_html()` returned a writeup,
which is already false for a draft and for a writeup held back from visitors.

For staff, the receipt is unchanged: the pages, with the check that read them and
the provider that ran it, under the line recording the check. Both panels — the
movie editor and Compose — render it from the film's record on load and replace it
from the check's response, so it is right without a reload, and the line under
the heading still says plainly that these are the pages the check consulted, not
citations for the writeup. One builder, `abh_writeup_sources_list()`, prints the
rows on both surfaces, so a row in the panel and a row on the page cannot drift
apart.

## What would make it a citation list

Two things, neither of them fully answered:

1. A source list that stands behind the prose that stayed, not behind the
   findings. That means the check reporting what held up as well, in a shape an
   editor can review, rather than the failures-only report it is graded on. The
   ranking is a step toward it: the check now says which claims each page
   carries, and that count orders the list. It is not the finish, because the
   count is the check's reading of a draft, it is not printed, and a row is still
   not a citation for the prose.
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
  `abh_writeup_sources_note()`, `abh_writeup_sources_list()`,
  `abh_writeup_sources_markup()`, `abh_writeup_sources_published_html()`,
  `abh_writeup_sources_with_support()` and `abh_writeup_sources_rank()` in
  `wp-content/mu-plugins/abh/claude-draft.php`.
- `abh_claude_fact_check_support()` and
  `abh_claude_fact_check_take_support()` in the same file read the ranking off
  the check's answer and cut it off the report.
- The store is called from `abh_ajax_claude_fact_check()`, the only door that
  runs a check.
- `abh_movie_page_body()` in `wp-content/mu-plugins/abh/movie-page.php` appends
  the published block after the writeup, only when it has one.
- The block's rules are in Additional CSS (post 7895 on the live site, exported to
  `wp-content/mu-plugins/abh/exports/additional-css.css`), sharing the "More
  credits" summary styling; the dark theme's overrides are in
  `wp-content/mu-plugins/abh/dark-mode.css`.
- The panels render `#abh_editorial_sources` (movie editor) and
  `#abh_fact_check_sources` (Compose).
- `tests/support/fact-check.php` pins the published markup, the absence of a
  dated line or a provider, and the empty cases; `tests/support/fact-check-live.php`
  pins the meta, the response and the published block against the live site;
  `tests/fact-check.spec.js` pins the panel's rendering from the response.
