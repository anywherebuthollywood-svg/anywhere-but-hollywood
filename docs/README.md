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

## Status

**Scope: physical media first.** The streaming wing (T2 in the register) is
written down and parked, not dropped — the register keeps the option and its
legal standing so the decision is not re-made from scratch later, but nothing is
being built against it now.

Both documents are **proposals awaiting decisions**, and this work sits on the
`physical_media_search_updates` branch beside the Orbit leg.

## Why these live here

The doctrine is written down because it gets re-litigated otherwise. Three
findings in particular are the kind that quietly get reversed by a well-meaning
change six months later: that sources are keyed on **collection membership** and
never on a vendor's private tag vocabulary; that a candidate is **scheduled**
rather than published, so the human gate is a veto instead of a queue; and that a
source returning nothing is a failure that must be **loud**, because the
storefront answers `HTTP 200` for collections that do not exist.
