# ABH ingestion & editorial architecture

Design notes for the alert + "upcoming properties" products. These are decision
records, not code documentation — read them before changing how the site learns
about a film.

- **[ingestion-doctrine.md](ingestion-doctrine.md)** — the governing principle
  (automate the labour, keep the judgment), the confidence router that decides
  whether a signal becomes an alert or an editorial note, the provenance spine
  every source writes into, the risks, and the metrics that keep automation
  honest.
- **[source-register.md](source-register.md)** — every source considered, ranked,
  with what it costs, what it is allowed to do, and what it actually returns.
  Vinegar Syndrome / OCN Distribution is the lead entry and the backbone of the
  physical layer.
- **[physical-media.md](physical-media.md)** — how a film's disc editions are
  catalogued and kept current: what the `abh_disc` model already does, the status
  and street-date spine that turns an edition into news ("going out of print",
  "back in print", "coming soon"), who fills it, and the specific changes the
  "More Like This" ranking needs.
- **[shopify-adapter.md](shopify-adapter.md)** — how a boutique storefront becomes
  a database in the disc search: the two paths that must never merge (a search
  someone is waiting on, and a cron walk), what the shipped Orbit leg already
  proves, the per-store config the register asks for, the variant and barcode
  rules, and an order of work that starts by measuring a walked Orbit before a
  second store is written.
- **[tmdb-prose-audit.md](tmdb-prose-audit.md)** — what the published writeups
  actually share with the TMDB synopsis and tagline stored on the same film: the
  method, the control that sets the noise floor, the eight hits and what they are
  made of, the deployment gap that stops the check running on live, and why the
  gate belongs at 8 words rather than 12.
- **[tmdb-compliance.md](tmdb-compliance.md)** — what TMDB's API terms actually
  bind us to (attribution, the six-month cache ceiling, non-sublicensable, and
  the clause reserving AI rights to TMDB), the two credit-block defects that were
  wrong and are now fixed, how the ceiling on derived plot beats is wired into the
  refresh cycle and the one product call that wiring left open, and the
  commercial-licence question that is still open and no commit can close.
- **[writeup-sources.md](writeup-sources.md)** — where a writeup's sources come
  from: the fact check is the only writeup surface that reads the web, so its
  receipt is what is kept on the film, shown to staff only, and why publishing it
  would need a different report and a different decision.
- **[seo-baseline.md](seo-baseline.md)** — what a crawler actually gets from the
  live site as of 18 October 2026: the 236 writeups the sitemap advertises, the
  catalog pages kept out of it and marked `noindex` to match — with one way in,
  an approved comment on the page — and the leaks in
  between — no description or share card on any page that is not a film, no
  canonical on the three category pages, four indexable pages that should not be,
  a sitemap entry that answers 302 to the login screen, and a title-linker that
  fires on the one blog post instead of the 236 writeups.
- **[reconciling-machines.md](reconciling-machines.md)** — the procedure for work
  that reached the server from a second machine before it reached the remote:
  freeze that checkout with `bin/report-machine-state.sh`, push its branches (and
  commit any loose files first), hash-gate the pushed bytes against what the
  server serves, merge the feature branch rather than that machine's `main`, prove
  the merged tree is byte-identical with `bin/check-live-drift.sh`, then tag the
  commit that matches the deploy. Also the three things it deliberately does not
  do, including making Live the trunk.
- **[taste.md](taste.md)** — what a member's own history says they will like
  next: the weights behind a rating, a saved film, a logged viewing, a public
  comment and a private note; the privacy rule that lets a note move the order
  without ever being quoted; why the ranker is the "More Like This" fingerprint
  score applied to a member rather than a new model; and the four things the
  Playwright spec proves, including that a planted note token appears nowhere in
  the page or the REST payload.
- **[memory-and-scaling.md](memory-and-scaling.md)** — what a request actually
  costs, and where the site breaks as it grows: what "256 MB" really is (a
  per-process ceiling, of which the coldest ordinary page uses 34 MB), the
  correction that the "More Like This" ranker reads the 327 writeups and not the
  catalogue, the two ceilings the code does have and what drives each, two
  refresh crons that need 250 days for a cycle at ten thousand films, a 462 MB
  offers table that has never deleted a row, and the three user lookups that
  still have no index underneath them (Google login on `abh_google_sub`, a
  `display_name` fallback in the mention resolver, and the admin Users list's
  sort by `user_registered`).

## Status

**Scope: physical media first.** The streaming wing (T2 in the register) is
written down and parked, not dropped — the register keeps the option and its
legal standing so the decision is not re-made from scratch later, but nothing is
being built against it now.

The ingestion documents are **proposals awaiting decisions**, but they are no
longer only proposals: the Orbit DVD leg they were written around is built and on
`main` (`abh/orbit.php`, `abh/orbit-snapshot.php`), registered as a database in the
disc search and shipped switched off, and the combined **Search Everything** press
and the daily thin pass ask it when it is on. What is still unbuilt is the Shopify
adapter that would point the same machinery at Vinegar Syndrome — see
`shopify-adapter.md`.

The two TMDB records travel with the writeup work they came out of, which is on
`main` beside them: that is where the fact-check prompt they were measured with
and the borrowing check both live.
`tmdb-prose-audit.md` is the exception: a record of what was measured, not a
proposal.

`memory-and-scaling.md` is the same kind of record, and it is written down
rather than remembered because the first version of it was wrong: it charged
the film page for a whole-catalogue scan that the page never runs. The numbers
it carries now are read from the database and the running site, which is what
makes them worth re-reading before the next estimate.

## Why these live here

The doctrine is written down because it gets re-litigated otherwise. Three
findings in particular are the kind that quietly get reversed by a well-meaning
change six months later: that sources are keyed on **collection membership** and
never on a vendor's private tag vocabulary; that a candidate is **scheduled**
rather than published, so the human gate is a veto instead of a queue; and that a
source returning nothing is a failure that must be **loud**, because the
storefront answers `HTTP 200` for collections that do not exist.
