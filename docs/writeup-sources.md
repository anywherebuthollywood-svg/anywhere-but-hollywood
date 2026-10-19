# Where a writeup's sources come from

A writeup used to be the one kind of row on this site with no record of what it
was built from. The disc editions got provenance first — provider, page URL, page
title — and the argument that made it safe was that a row's citation is checked
against a page the catalog actually returned. Writeups have the same problem in
a different place: the prose makes claims about casts, dates, locations and
money, and nothing on the film said which pages those claims were measured
against.

This records the first half of that: the pages behind a writeup, kept on the
film and shown to staff. Nothing is published.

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
  the provider returned them.
- `abh_writeup_sources_at` — when that check ran.
- `abh_writeup_sources_provider` — `deepseek` or `claude`.

The rows come from `abh_claude_search_sources()`, collected in
`abh_claude_message()` from both shapes the two providers speak: the hosted
search's `web_search_tool_result` block and the `citations` a text block can
carry. A row without a usable http(s) URL is dropped, a page already in the list
is not added twice, and the list stops at the cap. No list of pages is asked of
the model, because a model asked for citations writes plausible ones.

The record replaces the previous one when a check reads any pages, and is left
alone when a check reads none: a receipt that says which check read it (the date
is the check's own) stays honest under a newer check, and an empty list is not a
record. A check with no film to hang one on — a title typed by hand in Compose —
keeps nothing.

## Why staff only

The fact check reports only the claims that were wrong or that it could not
confirm; a claim that held up is left out of the report by design. So the pages
it read stand behind prose that was taken *out* as often as behind the prose that
stayed, and publishing them as the writeup's citations would cite sources for
text no longer on the page, in words nothing here has read. That is the argument
already written into `abh_claude_fact_check_note()`, and it has not changed.

What the editor gets instead is the receipt in the panel: the pages, with the
check that read them and the provider that ran it, under the line recording the
check. Both panels — the movie editor and Compose — render it from the film's
record on load and replace it from the check's response, so it is right without a
reload. The line under the heading says plainly that these are the pages the
check consulted, not citations for the writeup.

## What publishing would need

Three things, none of them in this change:

1. A source list that stands behind the prose that stayed, not behind the
   findings. That means the check reporting what held up as well, in a shape an
   editor can review, rather than the failures-only report it is graded on.
2. A decision on which sources are ours to publish. A hosted search returns
   pages we did not choose; naming them as the article's sources is an editorial
   endorsement, not a receipt.
3. A rule for what happens when the writeup changes after the check. The hash
   already says a check covers earlier text; a published citation would have to
   come off the page with it.

Until then the record is staff-only and the film page renders none of it.

## Where it lives

- `abh_writeup_sources_record()`, `abh_writeup_sources_store()`,
  `abh_writeup_sources_note()` and `abh_writeup_sources_markup()` in
  `wp-content/mu-plugins/abh/claude-draft.php`.
- The store is called from `abh_ajax_claude_fact_check()`, the only door that
  runs a check.
- The panels render `#abh_editorial_sources` (movie editor) and
  `#abh_fact_check_sources` (Compose).
- `tests/support/fact-check-live.php` pins the meta, the response and the
  no-pages case against the live site; `tests/fact-check.spec.js` pins the
  panel's rendering from the response.
