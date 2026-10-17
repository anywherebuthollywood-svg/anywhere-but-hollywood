# The Shopify adapter

How a boutique storefront becomes a **database in the disc search** — a row in
`abh_physical_catalog_providers()` that answers a film the way UPCitemdb and
UPCMDB do, so that **Search Everything** and the daily thin pass ask it and brief
the provider on what it found.

The research is already written down: `source-register.md` ranks
`vinegarsyndrome.com` as the lead source (T1), measures what its collection
endpoint returns, and ends with "the `orbit.php` doctrine applies unchanged and
should be copied rather than reinvented" and "build one adapter, not one
integration". What that document does not cover is the **read path** — how a shop
answers one film inside a search that a person is waiting on. That is this
document, and it is a plan, not a record: nothing below is built except the Orbit
leg it generalises from.

## Where this starts

- **Orbit DVD shipped** (`abh/orbit.php`, `abh/orbit-snapshot.php`, both on
  `main` and required by `abh-site.php`). It is registered as a catalog, ships
  **switched off** because the shop rate-limits bursts, and needs no key:
  `abh_orbit_ready()` returns true unconditionally.
- **It is already in the combined search.** `abh_physical_catalog_run()` loops
  every usable entry and calls `abh_physical_catalog_leg( 'orbit', … )`, so a
  press of **Search Everything** and a daily thin pass both ask it, its rows join
  the answer, and `abh_claude_physical_known_block()` briefs the provider on them.
  No wiring is outstanding; only the row's switch and a walked copy are.
- **Vinegar Syndrome is not code.** It appears in three places, all of them
  vocabulary: a label list in `disc-import.php`, the eBay brand list, and the
  labels the provider prompt prefers. There is no provider, no adapter and no
  walker pointed at `vinegarsyndrome.com`.
- One store is a leg. Two stores, and a third, are a platform with a per-store
  config row — which is the whole point of the register's "one adapter"
  instruction.

## Two paths that must never merge

The single most important design fact, and the one most likely to be
re-litigated: a shop is asked in two completely different contexts, and code
written for one must never run in the other.

| | Read path | Walk path |
|---|---|---|
| When | A press, or the daily thin pass | Cron |
| Waiting on it | A person, or a pass with 12 films queued | Nobody |
| Budget | 4 requests per PHP request | 4 pages per run |
| Writes | Nothing but a transient | The mirror table and its export |
| On a refusal | No rows, never an error | Stop, remember the page, try next week |

A press never walks. It answers from the mirror that the walk filled, and only
when the film is missing there and the budget allows does it spend one search on
the shop. Orbit already works this way by accident of its budget
(`abh_orbit_paused()` is true once four requests are spent, and the leg then falls
to `abh_orbit_snapshot_fallback()`); the adapter should make it a rule rather
than a side effect, because a store with a thousand products is a walk no
synchronous request can survive.

## What Orbit already proves

Everything a Shopify store needs, minus the per-store config:

- **One search per film**, the title alone. Shop titles carry no release year
  ("The Fury (Twilight Time)"), so a year in the query matches nothing; the year
  is only ever used to weigh a candidate.
- `search/suggest.json` with `resources[type]=product`, `resources[limit]=10`,
  and `resources[options][unavailable_products]=show` — sold-out rows are asked
  for, because an out-of-print pressing is the entire point.
- **No `fields` argument.** The shop answers one with HTTP 422, which the probe
  confirmed for every list tried. The default answer already carries title, type,
  vendor, tags, description and handle.
- **A product read only when the sku is missing**, because the search answer
  carries no variants. The sku is the reason the leg exists: Orbit's is often the
  real UPC (`851789003443`, and `851789003443U` on the second-hand copy), which is
  what UPCitemdb, the barcode lookup, and the eBay GTIN search all key on.
- **One request's worth of politeness**: a 4-request budget, a 20-minute cooldown
  on a refusal, and a refusal answered with no rows rather than a `WP_Error`, so a
  bonus source can never end a cascade the way a dead key does.
- **A named user-agent**, so the shop can throttle a robot without throttling a
  reader.
- **The mirror**: a table keyed on the shop's `handle` (a second sighting replaces
  the row), a weekly walk of four pages, a cursor in an option, and an export
  beside the plugin so a deploy carries a copy.

## What the adapter adds

1. **`abh_shopify_stores()`** — the config table, in the register's own shape:

   ```php
   'vs'      => array(
       'domain'   => 'vinegarsyndrome.com',
       'collect'  => array( 'going-out-of-print', 'going-out-of-print-pl' ),
       'upcoming' => array( 'preorder' ),
       'label'    => 'vendor',
       'format'   => 'product_type',
   ),
   ```

   A store is data: domain, which collections to walk, and which fields carry the
   label and the format.

2. **One provider per store, not one called "Shops".** Each store gets its own
   entry in `abh_physical_catalog_providers()` (`vs`, `severin`), with its own
   row, switch, budget, cooldown transient and walk cursor. A single generic row
   would make "which shop answered" unanswerable — and the edition rows already
   record the catalog that answered them.

3. **The mechanics extracted, not copied.** `abh_orbit_get()`,
   `abh_orbit_search_products()`, `abh_orbit_product()`, `abh_orbit_upc()` and
   `abh_orbit_product_to_fields()` become a shop module parameterised by store,
   with `abh_orbit_*` kept as thin wrappers so the four Orbit tests in
   `tests/physical.spec.js` keep asserting exactly what they assert today.

4. **The walk per collection, never store-wide.** This is the one place Orbit's
   own code must not be copied: its walk reads `/products.json?limit=250&page=N`
   and stops on a short page, while the register proved the store-wide endpoint
   **truncates** (seven pages, 750 unique products, pagination repeating) and that
   the collection endpoint is the one that terminates — `all-partner-label-releases`
   returned 250/250/250/222, 972 unique handles, ending on a short page. Orbit is
   small enough that its walk works; a store with a thousand products needs the
   collection endpoint, a cursor per collection, and de-duplication on `handle`
   across pages.

5. **Mirror rows that can answer a film with no request at all** — title, handle,
   vendor, format, label, year, region, upc, available — which is what the read
   path needs and what keeps a press free once the walk has been done.

## The variant question

The register keys its event diff on `(store, handle, variant_id)`; the disc model
has no variant axis, and one pressing sold as "Limited Edition Slipcover" and
"Standard Edition" is **one** `abh_disc` row on the film, not two.

Recommendation: keep the mirror product-level for the read path, exactly as
`abh_orbit_snapshot_facts()` already does — one row per pressing, sku taken from
the best variant by availability and barcode length (Orbit's rule in
`abh_orbit_upc()`) — and add variant-level columns only when the events work
starts, because that is the only consumer that wants them. A slipcover's sku is
then not lost, it is simply not a row.

This is an open decision, not a settled one; see the list at the end.

## Barcodes

A sku is not a UPC. It is UPC-adjacent — present on 972 of 972 sampled variants —
and handing a barcode database a sku that is not a barcode spends a lookup to
answer nothing, and can mis-file a row if it happens to parse.

The rules already in place are the rules to keep, not to relax per store:
`abh_upcitemdb_upc_codes()` reads a code out of a free-form sku (suffix and all),
and `abh_disc_sanitize_fields()` accepts only 8, 12, 13 or 14 digits. A store
whose sku is genuinely its own numbering simply arrives with `upc` empty, which is
the correct answer and what the panel's `no barcode` line is for.

## Loudness

Two of the register's six cautions are about looking healthy while ingesting
nothing, and both become the adapter's own checks:

- **A `200` is not an existence proof.** A mistyped collection returns
  `{"products":[]}` with HTTP 200 while its HTML page returns 404, so a configured
  handle must be confirmed against the page, and "configured, walked, zero
  products, no error" must raise a notice rather than settle quietly. Orbit's
  notice machinery (`abh_orbit_alert_*`) is the pattern.
- **`products_count` never sizes a pull.** Severin's `clearance` advertises 316
  and returns about twenty. Reconcile what a walk actually wrote against what the
  shop advertises, and investigate a large shortfall rather than page to a number
  that is a lie.

## What it buys the search

The point of the catalog-first disc search is that the catalogs answer first and
the provider is briefed on what they answered. A shop is worth adding because its
whole business is **pressings that are out of print** — the ones no in-print
distributor carries — and because its sku is often the barcode for them:

- rows arrive with a `upc`, so the brief's `no barcode` becomes rarer and the
  merge has a code to confirm against;
- the `Formats with nothing on file` line stops claiming a format is missing when
  a boutique pressing of it exists;
- a mirrored row costs **nothing per film** after the walk, so the thin pass's
  cost per filled film falls — the same argument that justifies the catalog half
  of the combined search in the first place.

It buys nothing on the provider side: no prompt changes, no new trigger, no
change to the brief's format.

## Order of work

1. **Ship what exists.** `discs.php`, `orbit.php` and `orbit-snapshot.php` are
   required by `abh-site.php` and were missing from the deploy list; that is fixed
   in the deploy environment, so the three now travel with the rest.
2. **Turn Orbit on and measure it.** Switch the row on, let the weekly walk fill
   the mirror (four pages a run), then run `wp abh physical-thin-search` and watch
   the pass's own counters: how many films the catalog half fills, how many it
   leaves to the provider, how often the shop pauses. If a walked shop does not
   move those numbers, the adapter is not worth building.
3. **Extract the mechanics** into the shop module with the Orbit tests unchanged.
   Pure refactor, so it lands or it does not.
4. **Add `vs`**: config, provider entry, row shipped off, collection walker with a
   per-collection cursor, and the same test shapes the Orbit leg has — one request
   per film with the title alone, a refusal that never ends the cascade, the mirror
   answering when the shop pauses, and a finished walk that writes its copy and
   starts again.
5. **`severin` is config only** once the store shape proves out — unless the
   register's open question about configuring it on the same day is answered
   otherwise.
6. **The register's event table stays out of scope.** Going-out-of-print alerts
   from tag changes are a different pipeline with a different consumer; this
   document is only about the search and the mirror that feeds it.

## What would make it not worth it

A shop is a shop, not a disc database: it stocks what it sells. If a fully walked
Orbit still leaves most thin films thin, the honest conclusion is that a
storefront is a bonus source and the second store is not worth its politeness
budget. Step 2 exists to answer that before step 4 is written.

## Open decisions

- **Variant axis**: product-level rows for the read path, variant-level only for
  the event diff — or `abh_disc` gains a variant column first. Recommendation:
  product-level now.
- **Live fallback on a mirror miss**: may the read path spend one live search when
  the mirror has nothing, as Orbit does? Recommendation: yes, within the same
  4-request budget.
- **Shared or separate budgets** when two stores are on: one budget per PHP
  request across all shops, or four each. Recommendation: four each, since the
  budget exists to protect one shop from one burst.
- **Walk cadence per store**: Orbit walks weekly, four pages. A store with a
  thousand products takes most of a month at that rate, which is correct for a
  mirror and too slow for a departure notice. Decide which of the two the walk is
  for before writing the schedule.
- **Whether Severin is configured the day the adapter lands**, or after a full VS
  walk has been measured.
