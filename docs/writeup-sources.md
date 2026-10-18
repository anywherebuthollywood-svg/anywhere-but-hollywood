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

## What a visitor sees

The film page prints the same rows again, under the writeup, headed **Sources for
this writeup**. The block is a `<details>` with no `open` attribute and is drawn
like "More credits": closed by default, the same gold summary and chevron, so a
film page keeps its shape when a check read twenty pages.

The heading is the site's choice; the line under it is what keeps the heading
honest. It says what the list actually is — "The 18 pages the check on 17 Oct
2026, 16:33 read." — and the date is the check's own (`abh_writeup_sources_at`).
That line does not go stale when the writeup moves, because it records a check
that happened rather than a claim that this sentence was checked. The provider is
left out: which machine read the pages is the desk's business. So is the count of
findings, which stays in the panel.

Two things follow from the record being the check's receipt rather than a
citation list, and both are known:

- The report lists what was wrong or could not be confirmed, so a page in the
  list stood behind a line that may have come *out* of the writeup. The dated
  line is the whole of the block's claim: it names the check, not the prose.
- The pages are the hosted search's, not ours. We did not choose them and do not
  endorse them, and the line says they are what the check read, not that they are
  good.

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

Two things, neither of them in this change:

1. A source list that stands behind the prose that stayed, not behind the
   findings. That means the check reporting what held up as well, in a shape an
   editor can review, rather than the failures-only report it is graded on.
2. A decision on which sources are ours to publish. A hosted search returns pages
   we did not choose; naming them in the body of the article would be an
   editorial endorsement, not a receipt.

The third thing this once listed — what happens when the writeup changes after
the check — is answered by the dated line rather than by taking the block down.

## Where it lives

- `abh_writeup_sources_record()`, `abh_writeup_sources_store()`,
  `abh_writeup_sources_note()`, `abh_writeup_sources_list()`,
  `abh_writeup_sources_markup()` and `abh_writeup_sources_published_html()` in
  `wp-content/mu-plugins/abh/claude-draft.php`.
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
- `tests/support/fact-check.php` pins the published markup, the dated line, the
  no-provider rule and the empty cases; `tests/support/fact-check-live.php` pins
  the meta, the response and the published block against the live site;
  `tests/fact-check.spec.js` pins the panel's rendering from the response.
