# Source register

Every source considered for the alert and "upcoming properties" products, ranked
by what it actually returns against what it costs and what it is permitted to do.

The scope here is **physical media**. T1 and T3 are the disc side and they carry
the register; the streaming wing is T2, recorded and deferred rather than
removed. See `README.md`.

## How to read this

Each entry records four things: **what it is**, **what it is allowed to do**,
**what it returned when probed**, and **what it is good for**. Claims are marked
as *verified* (fetched and measured) or *inferred* (reasoned from a
specification or from partial evidence). Where the two disagree, the register
says so rather than picking the tidier story.

## Tiers

| Tier | Description | Verdict |
|---|---|---|
| **T1** | Documented, first-party, structured endpoints | **Do this** — the backbone |
| **T2** | Legal feeds that lead the market (EU trade RSS) | **Deferred** — the streaming wing, parked |
| **T3** | Boutique/label slates (own stores, opted-in email) | **Do this** — highest unique value |
| **Stopgap** | Grey-zone, single-service scrapers | Optional |
| **Avoid** | HTML scraping, hand-typed data, consumer roundups | **Do not** |

---

# T1. Vinegar Syndrome / OCN Distribution — the lead source

## What it is

`vinegarsyndrome.com` is not one label's shop. It is the storefront for **OCN
Distribution**, the fulfilment and distribution arm that carries around sixty
independent film labels. Sampling 750 products returned **59 distinct vendors**
(*verified*):

> Vinegar Syndrome (and its Archive / Labs / Ultra / Pictures / Retail
> sub-labels) · Cinématographe · Degausser Video · Distribpix · Iconoscope ·
> Pink Line · Reviver · AGFA · Canadian International Pictures · Dekanalog ·
> Kani · KimStim · Klubb Super 8 · Saturn's Core · Yellow Veil Pictures · Utopia
> · Music Box Selects · Film Movement (and Classics) · Icarus Films · Factory 25
> · Dark Star · Shudder · XYZ Films · Umbrella Entertainment · Something Weird ·
> Bleeding Skull · Cartuna · ETR Media · Gunpowder & Sky · Brainstorm Media ·
> Dark Sky · IFC Films · Magnolia Pictures · Several Futures · VHSHitfest ·
> Watermelon Pictures · Wild Eye Releasing · Big World Pictures · Bizarro ·
> Circle Collective · Delirium Home Video · Etiquette Pictures · The Film Desk ·
> The Horror Section · Memory · Muscle · Pulse Video · Subkultur USA ·
> Fantagraphics · Image Comics · and others.

That list is ABH's remit almost exactly — cult, exploitation, international,
restoration, boutique. Fetching it one label at a time was the earlier plan for
Tier 3. **One endpoint replaces most of that**, which is the single biggest
scaling win in this register.

## What it is allowed to do

This is not scraping, and the distinction is the reason it leads the register.

- `robots.txt` declares `User-agent: *` / `Allow: /`. *Verified.*
- The store publishes an **`agents.md`** addressed to AI agents, listing the
  read-only endpoints. *Verified.*
- It implements the **Universal Commerce Protocol** (UCP), version
  `2026-08-25`, with a discovery document at `/.well-known/ucp` and an MCP
  endpoint at `/api/ucp/mcp`. *Verified.*

`agents.md` documents the collection endpoint as the sanctioned read of catalog
data. Permission is written down rather than inferred, which places this source
above an RSS feed in the ranking, not merely beside it.

## Endpoints

| Endpoint | Returns | Use |
|---|---|---|
| `GET /collections/{handle}/products.json?limit=250&page=N` | Product array for one collection | **Primary ingestion** |
| `GET /collections.json` | First 30 collections only | **Avoid for discovery** — see caution 4 |
| `GET /products/{handle}.json` | One product | Backfill |
| `GET /sitemap.xml` | Sitemap index | Existence checks |
| `GET /agents.md` | Machine-facing contract | Re-check before trusting |
| `POST /api/ucp/mcp` | MCP; `search_catalog`, cart, checkout | On-demand catalog lookup |

Rate limiting is stated in `agents.md`: the MCP endpoint is limited per IP and
clients must back off on `429`. Read-only collection reads carry no stated key
requirement.

## Payload shape

*Verified* from `/collections/going-out-of-print-pl/products.json`.

**Product:** `id`, `title`, `handle`, `body_html`, `vendor`, `product_type`,
`tags`, `variants`, `images`, `options`, `created_at`, `published_at`,
`updated_at`.

**Variant:** `id`, `title`, `sku`, `price`, `compare_at_price`, `available`,
`grams`, `requires_shipping`, `taxable`, `position`, `option1..3`,
`featured_image`, `product_id`, `created_at`, `updated_at`.

Mapping onto the spine is direct:

| Payload field | Spine meaning |
|---|---|
| `vendor` | **Label** — maps onto ABH's label taxonomy |
| `product_type` | **Format** — see distribution below |
| `tags` | Lifecycle enrichment (**never** the identity key) |
| `variants[].sku` | Pressing identifier, UPC-adjacent |
| `variants[].price` / `compare_at_price` | Price and markdown |
| `variants[].available` | Stock state |
| `published_at` | Announcement date |
| `title` / `handle` | Match key to an ABH film record |

**Format distribution** across the 750 sampled products (*verified*):

> Blu-ray 415 · 4K UHD/Blu-ray 141 · Blu-ray/DVD 127 · DVD 29 · VHS 11

plus clothing, books, vinyl, posters, skateboards and reward items, which the
pipeline must filter out. `product_type` is the filter key.

## The lifecycle vocabulary

This is the find. The store publishes its own lifecycle state in tags, and the
states map onto the confidence router without inference.

| Tag | Count | Meaning | Route |
|---|---|---|---|
| `LTD-INSTOCK` | 224 | Limited edition available | — |
| `LTD-PL-INSTOCK` | 87 | Partner-label limited edition available | — |
| `sold-out-LTD` | 211 | Slipcover run exhausted | Editorial colour |
| **`GOOP`** | 33 | **Going Out Of Print** | **Alert** |
| **`GOOP-70`** | 2 | **OOP + 70% off** | **Alert** |
| `OOP` | 191 | Already out of print | Archive / "gone" |
| `OOP-MERCH` | 5 | Merchandise, not film | Filter out |
| `recent-oop` | 3 | Recently went OOP | "Gone" alert |
| `PO-JUNE26`, `PO-DEC25`, `PO-DEC2025-60` | 25+ | Pre-order slate | **Editorial** |

Counts are *verified* across the 750-product sample and are a snapshot of one
day, not a constant.

**The discounts are real and were checked against prices** (*verified*):

- *Last Gasp*, tagged `GOOP-70` → $10.49 against $34.98 list = **70% off**
- *Sinistre*, tagged `PO-DEC2025-60` → $13.99 against $34.98 list = **60% off**

So a departure arrives already carrying its urgency. The alert writes itself:

> *Last Gasp* is going out of print at 70% off — last chance.

## The collections

Collections are the stable, public, user-facing surface — and the recommended
identity key. *Verified* handles, with the count returned by
`/collections/{handle}/products.json?limit=250`:

| Handle | Count | Meaning |
|---|---|---|
| `going-out-of-print` | 35 | VS titles going OOP — **alert** |
| `going-out-of-print-pl` | 84 | Partner-label titles going OOP — **alert** |
| `preorder` | 40 | VS pre-order slate — **the "upcoming properties" feed** |
| `sold-out-oop` | 222 | Already gone (VS) |
| `sold-out-oop-pl` | 26 | Already gone (partner labels) |
| `ltd-instock` / `ltd-instock-pl` / `ltd-instock-all` | 237 / 250 / 250 | Limited editions still available |
| `out-of-stock-limited-editions-vs` / `-pl` | — | Limited editions exhausted |
| `{year}-releases`, `{year}-partner-label-releases` | 267–363 | Slate by year |

`going-out-of-print` plus `going-out-of-print-pl` give **119 titles currently
mid-departure** on the day of probing. That is the physical-media "leaving
soon" that no general-purpose service publishes.

**Handles are per-store, not shared.** Severin's pre-order collection is
`pre-order`, with the hyphen; Vinegar Syndrome's is `preorder`, without it. The
adapter therefore carries its handle list per store — see the configuration
table — and never assumes a shared handle vocabulary. *Verified on both.*

## Six cautions

These are the findings that will otherwise be re-litigated later, so they are
stated flatly. The first four concern **identity and change detection**; the
last two are **silent failures** — ways this pipeline can look perfectly healthy
while ingesting nothing.

**1. Key on collection membership, never on tags.** The tag vocabulary is the
store's private, marketing-driven bookkeeping and it churns — the sample
contains campaign tags such as `LD26-OOP-Day1..7` and `LD26-DD7-60`, which are
artefacts of a daily drip-sale and mean nothing outside it. Collection URLs are
in the store's own public navigation and change far more slowly. **Tags
enrich; collections identify.**

**2. `updated_at` is useless for change detection.** Every variant sampled
reported `2026-10-05` — the day of probing — because inventory sync touches
every row. A naive diff on `updated_at` would fire on the whole catalog. Keep
**our own snapshots** and diff those, which is what the spine's `raw_payload`
column is for.

**3. `/products.json` truncates; use per-collection reads.** Seven pages at
`limit=250` returned only **750 unique products**, yet the year collections
alone (`2026-releases` 363 + `2025-releases` 332 + `2024-releases` 274) imply
well over 1,300. Pagination repeats rather than exhausting. Per-collection
endpoints are both the reliable path and the documented one.

**4. `/collections.json` is capped at 30 — it is not a catalog.** *Verified:* it
returned exactly **30** collections for Vinegar Syndrome and exactly **30** for
Severin, while the Vinegar Syndrome home page markup carries **215** distinct
collection handles. Do not use it for discovery. Read handles from the store's
own navigation markup or `sitemap_collections_1.xml`, then confirm each one.

**5. A `200` does not mean the collection exists.** *Verified:* for a handle that
does not exist, `/collections/{handle}/products.json` returns `HTTP 200` with
`{"products":[]}`, while the collection's HTML page returns `404`. A typo'd or
renamed handle therefore yields a pipeline that looks healthy, makes its six
requests a day, and ingests nothing — silently and indefinitely. **Confirm every
configured handle against its HTML page status before trusting it, and treat
"configured, zero products, no error" as an alertable condition**, never as a
quiet one.

**6. `products_count` is not a size.** *Verified:* Severin's `clearance` reports
`products_count = 316` in `/collections.json`, but both
`/collections/clearance/products.json` (**20**) and the clearance HTML page
(**24** linked products) agree the real figure is around twenty — an
overstatement of roughly fifteen times. Nor is it a truncation artefact running
the other way: Severin's `blu-ray` advertises 586 and returns 409. Cause not
established. **Never size a pull from `products_count`; reconcile the advertised
figure against what is actually returned and investigate any large shortfall.**

## What it gives ABH

- **A physical-media "leaving soon"** — first-party, dated, discounted, and
  currently unserved by anyone else.
- **The boutique label taxonomy** for free, as `vendor`.
- **A pre-order slate** for the editorial surface, where low confidence is
  acceptable.
- **A disc-availability oracle** via the UCP `search_catalog` tool, usable by
  `discs.php` / `physical-catalogs.php` to answer "does this film exist on
  physical media?" — a question the site currently cannot answer. Coverage is
  limited to OCN-distributed titles.

## What it is not

OCN is not the whole market. Criterion, Arrow, Kino Lorber, Shout/Scream
Factory, MVD, Second Sight and Eureka run their own stores and appear here only
where they have a distribution arrangement. This is **the OCN-distributed
slice**: large, coherent and squarely on-remit, but a slice. `source_origin`
must stay honest about that.

---

# The Shopify adapter

**Build one adapter, not one integration.** The same storefront platform runs
many boutique labels, so the unit of work is a *platform* adapter with a
per-store configuration. That is the "maximise automated scaling" lever applied
concretely: the second label is configuration, not code.

Directory-shape *verified* on `severinfilms.com`, which serves
`/products.json` **200** and `/agents.md` **200** exactly as Vinegar Syndrome
does.

## Configuration table

| Store key | Domain | Departure collections | Upcoming slate | Notes |
|---|---|---|---|---|
| `vs` | `vinegarsyndrome.com` | `going-out-of-print`, `going-out-of-print-pl` | `preorder` | Lead source; ~59 labels via OCN |
| `severin` | `severinfilms.com` | `clearance` | `pre-order` | Own store; also `blu-ray`, `uhd` |

Proposed shape, matching the house convention of a small readable config over a
clever abstraction:

```php
'vs'      => array(
    'domain'   => 'vinegarsyndrome.com',
    'collect'  => array( 'going-out-of-print', 'going-out-of-print-pl' ),
    'upcoming' => array( 'preorder' ),
    'label'    => 'vendor',
    'format'   => 'product_type',
),
'severin' => array(
    'domain'   => 'severinfilms.com',
    'collect'  => array( 'clearance' ),
    'upcoming' => array( 'pre-order' ),
    'label'    => 'vendor',
    'format'   => 'product_type',
),
```

## Cadence and conduct

The `orbit.php` doctrine applies unchanged and should be copied rather than
reinvented — one pull per collection per interval, a per-request budget, a
cooldown on refusal, the raw item filed before it is used, the row shipped
**switched off** until an admin turns it on.

Concretely: **about six requests a day**, honour `429`, set an identifying
user-agent, cache. Compare with the hand-typed alternative, which is not a
slower version of this — it is a different activity that does not compound.

## Adapter output

Per collection, per day: fetch → store `raw_payload` → diff against the previous
snapshot → emit events → route by confidence.

| Change observed | Event | Surface |
|---|---|---|
| Title appears in `going-out-of-print*` | Going out of print | **Alert** (high confidence — the store said so) |
| Title moves to `out-of-print` | Gone | Alert / archive |
| New `GOOP-*` markdown appears | Last chance, N% off | **Alert** |
| Title appears in `preorder` | Announced | **Editorial** |
| Title appears in `{year}-releases` | Slate addition | **Editorial** |

The first three are promises and route to alerts. The last two are hunches and
route to editorial. Same fetch, same table, different queue — this is the
confidence router from the doctrine doing its job on real data.

---

# T2. EU trade feeds — the streaming wing — **DEFERRED**

> **Parked, not dropped.** The scope is physical media for now. This tier is
> recorded so that its options and their legal standing are already established
> when the streaming wing is picked up again. No work is scheduled against it.

RSS/Atom feeds from EU broadcast trade press. A **leading indicator** for what
is coming to streaming, and RSS is an explicit syndication licence, so the legal
standing is clean.

| Source | Status |
|---|---|
| Broadband TV News | **Later** |
| C21 Media | **Later** |
| Advanced Television | **Later** |

`fetch_feed()` (SimplePie) is present in the WordPress tree, so ingestion needs
no new dependency. The `orbit.php` rules apply again: one pull per interval,
cache, raw item filed before use, off by default.

This tier supplies the *streaming* half of "upcoming properties". It is the
weaker product of the two — deals announced with no dates are low-confidence by
nature and route to editorial — which is why the physical layer leads.

---

# Stopgap — **DEFERRED** (streaming)

| Source | Status |
|---|---|
| uNoGs | Netflix-only grey-zone scraper. **Optional**, not relied upon; parked with the streaming wing. |

---

# Avoid

| Source | Why |
|---|---|
| T1 consumer roundups (What's on Netflix, Decider, Cord Cutters) | Hand-curated by third parties; skip |
| Criterion / boutique **sites fetched as HTML** | 403s bots; the RSS/email/JSON routes are better or equal. Use `agents.md` where present |
| Hand-typed departure dates | The `whatisleaving.com` pattern: 6,500 rows typed by hand. Derive the bulk; use feeds only for edges nobody covers |
| Enterprise media intelligence (Ampere, Omdia/Kagan, Gracenote, Xperi) | Out of scope on cost |

---

# Probe log

Re-runnable, for whoever picks this up next. Fetched with an identifying
user-agent.

```bash
UA='Mozilla/5.0 (compatible; ABH-research)'

# Permission and contract
curl -sS -A "$UA" https://vinegarsyndrome.com/robots.txt
curl -sS -A "$UA" https://vinegarsyndrome.com/agents.md
curl -sS -A "$UA" https://vinegarsyndrome.com/.well-known/ucp

# The departure collections and the upcoming slate
curl -sS -A "$UA" 'https://vinegarsyndrome.com/collections/going-out-of-print/products.json?limit=250'
curl -sS -A "$UA" 'https://vinegarsyndrome.com/collections/going-out-of-print-pl/products.json?limit=250'
curl -sS -A "$UA" 'https://vinegarsyndrome.com/collections/preorder/products.json?limit=250'

# Handle discovery — from the store's markup, never from /collections.json
curl -sS -A "$UA" https://vinegarsyndrome.com/ | grep -o '/collections/[a-z0-9-]*' | sort -u

# Validate a handle: the JSON lies, the HTML page does not
curl -sS -A "$UA" -o /dev/null -w 'html=%{http_code}\n' https://vinegarsyndrome.com/collections/going-out-of-print-pl
curl -sS -A "$UA" 'https://vinegarsyndrome.com/collections/going-out-of-print-pl/products.json?limit=250'

# Same shape on another label — note the different handle vocabulary
curl -sS -A "$UA" https://severinfilms.com/collections.json
curl -sS -A "$UA" 'https://severinfilms.com/collections/pre-order/products.json?limit=250'
```

Note: `sitemap_products_1.xml` / `_2.xml` returned **0 bytes** when requested
bare. The sitemap index lists them with `?from=…&to=…` parameters, so those
parameters are required. *Verified.*

## Still open

- **Why `products_count` overstates** (caution 6): whether it counts unpublished
  or channel-restricted products, or is simply stale. Worth knowing before the
  coverage check is written.
- Confirm `sitemap_collections_1.xml` as the full handle source, now that
  `/collections.json` is known to be capped (caution 4).
- If the MCP `search_catalog` route is to back the disc-availability oracle, read
  `mcp.openrpc.json` for the tool schema and confirm the per-IP rate limit
  empirically before wiring it to a page.
- Decide whether Severin is configured on the same day or deferred until the
  adapter is proven on one store.


