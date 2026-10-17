# Ingestion doctrine

## The principle

**Automate the labour, keep the judgment.**

Scale does not come from removing the human. It comes from raising the ratio of
machine work to human decisions. The failure this is written against is
`whatisleaving.com`: a genuinely useful product whose 6,500 dated rows were
hand-typed, which means it cannot grow and cannot correct itself. The target is
one hundred items ingested, ten surfaced, one decision taken.

Everything below follows from that one sentence.

## The ratio

| | Items ingested | Surfaced to a human | Human decisions |
|---|---|---|---|
| Bad pipeline | 100 | 100 | 100 |
| Target | 100 | 10 | 1 |

If the human sees everything, the machine has done nothing but typing. If the
human sees nothing, there is no curation and the product is a feed. The whole
design exists in the gap between those two.

## Scope: physical media first

This is scoped to **physical media**. That is where the evidence is strongest and
where nobody else publishes anything: a distributor that states its own
departures, with dates and markdowns, and a written licence to read it. The
streaming wing is recorded in the source register and deferred there — parked,
not dropped.

Nothing below is streaming-specific, so the doctrine holds either way. Where a
rule was learned from the disc side, the register says so.

## Five rules

**1. Machines propose; humans dispose; the database records who decided.**
Every proposed item carries `source_origin`, `confidence`, `verified`,
`verified_by` and `lab_candidate_id`, so that "why is this on the site" always
has an answer that is not a guess. This is the one good instinct already visible
in the prior art, and it is kept.

**2. Nothing publishes without a human signature — but a signature may cover a
batch.** `claude-draft.php` already states this contract about itself, in its
own header: *"Fills the writeup box only — it does not publish or touch viewing
options."* That is the rule, already implemented, for the first surface.

**3. Every proposal shows its provenance and its confidence.** Curation is only
*clearly* human if the human can see why the machine proposed the item. Blind
approval is not curation; it is rubber-stamping with extra steps. A proposal
that cannot explain itself is a bug, not a success.

**4. The machine pre-rejects before the human looks.** Deduplication, off-remit
filtering, and no-signal drops all happen upstream of the inbox. Human attention
is the scarcest resource in this system and must never be spent on something the
machine already knew was worthless.

**5. A source that returns nothing must say so.** Silence is not success, and a
healthy-looking pipeline that ingests nothing is the most expensive failure in
this system because nothing surfaces it. A configured source that yields zero
rows, or far fewer than its own advertised count, raises a flag rather than
settling into a quiet routine. The evidence for this rule is in the source
register's cautions 5 and 6: the storefront returns `HTTP 200` for collections
that do not exist, and advertises counts roughly fifteen times larger than what
it will actually return. Both failures are invisible in a log that only records
errors.

## Where the human gate sits

Three models were considered:

| Model | Description | Verdict |
|---|---|---|
| Per-item approval | Every item waits for a human | **Rejected.** Highest control, does not scale. This is the hand-typing failure with a nicer interface. |
| Threshold routing | High-confidence, low-impact items auto-pass into a *scheduled* queue; everything else waits in a review inbox | **Adopted** |
| Fully autonomous + audit log | Machine publishes, humans read the log afterwards | **Rejected.** Not "clearly human curation" by any honest reading. |

The reason threshold routing is affordable here — rather than being a
compromise between the two rejected poles — is that **the scheduled queue
already exists in the codebase.** `editorial.php` holds `abh_writeup_hold_until()`
and `abh_writeup_is_held()`; the admin has `abh_list=scheduled`; and Quick Edit
takes a go-live time that is deliberately *not* the site clock.

So an auto-passed candidate lands **scheduled with a future go-live**, visible
and reversible. The human gate becomes a **veto**, not a queue of work.
Automation does one hundred per cent of the filing; the human intervenes only
where they disagree. That is how "as much automation as we can" and "clearly
human curation" stop being in tension.

**Consequence for whoever builds this:** auto-passed items must be scheduled,
never published. The moment an auto-passed item publishes directly, the veto
disappears and this whole design collapses into the third rejected model.

## The confidence router

One ingestion path, one candidate table, two output surfaces. The only thing
that differs is how much the machine is allowed to promise.

| Signal shape | Confidence | Surface | Language |
|---|---|---|---|
| Live, dated, first-party verified | High | **Alert** | "Leaves Tuesday" |
| Dated, first-party, future event | High | **Alert** (scheduled) | "Last chance — out of print" |
| Announced, dated, not yet shipped | Medium | **Editorial + later alert** | "Announced for March" |
| Deal announced, no dates | Low | **Editorial only** | "On the radar" |
| Unverifiable rumour | — | **Reject** | — |

The alert pipeline needs high confidence because an alert is a **promise**. The
editorial pipeline tolerates low confidence because an editorial is a **hunch**,
provided it is labelled as one.

**Never let the two languages mix.** A speculation published in the alert voice
is a lie the site told its readers. A confirmed fact published in the hedging
voice is a site that cannot be trusted to know anything. Speculation must read
as speculation — "on the radar" is not "confirmed" — and the confidence field is
what enforces that, not editorial discipline under deadline.

## Two surfaces, one loop

The editorial surface is not a different product from the alert pipeline. It is
**the acquisition layer for it**:

> A reader sees "Severin is restoring X" → registers interest in X → X lands on a
> service or a label reissues it → the alert fires.

Editorial acquires the audience; alerts retain it. Building them as separate
stacks would duplicate the ingestion, the provenance and the review UI while
losing the loop.

## The provenance spine

One table, every source, both surfaces. Proposed as schema v7
(`ABH_LIBRARY_DB_VERSION` 6 → 7 in `library-store.php`, built through the
existing `dbDelta` path — see `abh_library_install_table()` for the house
pattern).

| Column | Purpose |
|---|---|
| `id` | Primary key |
| `film_id` | Nullable — a candidate may arrive before the film exists |
| `source_origin` | `vs:collection:going-out-of-print-pl`, `feed:broadbandtvnews`, `email:severin`, `orbit`, `manual` |
| `raw_payload` | The captured item exactly as received |
| `extracted_*` | title, service, country, provider, date, event_type, monetization, format, label |
| `confidence` | The routing key |
| `state` | `new` → `auto` \| `inbox` → `approved` \| `rejected` → `scheduled` → `published` |
| `verified` / `verified_by` / `verified_at` | Who decided, and when |
| `lab_candidate_id` | Link back to the ingestion event |
| `published_surface` | `editorial`, `alert`, or both |
| `go_live_at` | Feeds `abh_writeup_hold_until` |

**`raw_payload` is not optional.** Storing the source item means a later
re-derivation never requires re-fetching. `orbit-snapshot.php` already argues
this case in its header — the snapshot exists so a block cannot take the
pressings with it — and the same argument applies with more force to a daily
feed: if you did not keep what you were told, you cannot re-read it without
asking again.

## The legal line

| Method | Standing | Decision |
|---|---|---|
| Documented JSON endpoint (`agents.md`, `robots.txt` Allow) | Explicit permission | **Preferred** |
| RSS / Atom feed | Explicit syndication licence | **Fine** |
| Opted-in email | Lawful receipt | **Fine** |
| HTML scraping | ToS breach | **Avoid** |

Facts are not copyrightable. Extract `{title, service, country, date,
event_type}`, then write the site's own expression through `claude-draft.php`.
This is precisely what the `source_origin` / `verified` / `lab_candidate_id`
pattern encodes, and it is why the register ranks a documented endpoint above an
RSS feed: permission that is written down beats permission that is inferred.

## Risks and mitigations

**The treadmill.** "Upcoming" content goes stale and a stale section teaches
readers to stop looking. **Mitigation:** anchor the cadence to monthly label
slates rather than news spikes, and kill a section that has gone quiet rather
than let it rot.

**Filtering is the moat.** An LLM that accepts everything builds a worse
JustWatch. The value is not fetching the feed; it is rejecting almost all of it.
**Mitigation:** aggressive pre-rejection (rule 4), measured by the
false-positive rate below.

**Speculation contaminating the alert voice.** See above. **Mitigation:** the
confidence field, not discipline.

**Anthropic cost.** Never call an LLM per pageview. **Mitigation:** batch and
cache; the existing `tests/support/quota.php` already blocks Anthropic calls
from the test suite and this is the institutional expression of the same
discipline.

**Alert and editorial surfaces merging.** Alerts are promises; editorials are
hunches. A reader who learns the difference cannot tell which is which has lost
the ability to trust either. **Mitigation:** `published_surface` is an explicit
column.

**Single-vendor dependence.** If a source's storefront changes, the layer that
depends on it goes dark. **Mitigation:** `source_origin` is source-agnostic, and
the adapter is written per *platform* (Shopify) rather than per *shop*, so the
next label is configuration rather than code — and every configured handle is
validated at setup and re-checked by a daily coverage check, because a source can
go dark without ever raising an error (rule 5; source register cautions 5 and 6).

## Metrics: the control loop

"As much automation as we can" must be measured, not asserted. Four numbers:

| Metric | Meaning |
|---|---|
| Auto-pass rate | How much the machine handles unattended |
| **Human override rate** | **The dial.** Low → loosen the threshold. Climbing → tighten it. |
| False-positive rate | What slipped past pre-rejection |
| Seconds per decision | Whether the inbox actually scales |

The human override rate is the one that matters. It converts a slogan into a
tunable control loop, and it is the only honest evidence that a threshold is set
correctly.

## What already exists

Roughly seventy per cent of the machinery for this principle is already in the
tree. It was built for other reasons and it fits.

| Capability | Where |
|---|---|
| Voice-matched synthesis | `claude-draft.php` (5 Facebook writeups with the most link clicks — the site link rides in the Page's first comment — then the most engagement, as voice examples) |
| Proposes without publishing | `claude-draft.php`, stated in its header |
| Physical-discovery leg | `abh_claude_physical_from_provider()` — on the provider the disc search is set to, Claude or DeepSeek |
| Scheduled publication + future go-live + Quick Edit | `editorial.php`, `abh_list=scheduled` |
| Moving a scheduled writeup back to Draft, one film or in bulk | `editorial.php`, `abh_writeup_move_to_draft()`, Quick Edit's and Bulk Edit's Status column |
| A Quick Edit click answered even when the page came back without its row handler | `editorial.php`, the movies list footer script |
| Why Quick Edit is missing on a row another session is editing | Core, not the plugin: `_edit_lock` marks the row `wp-locked` and `list-tables.css` hides `.row-actions .inline` and `.trash` on it until the 150s window (`wp_check_post_lock()`) passes |
| Source etiquette: budgets, cooldown, snapshot, off by default | `orbit.php`, `orbit-snapshot.php` |
| Versioned schema migration | `ABH_LIBRARY_DB_VERSION` + `dbDelta` in `library-store.php` |
| AI cost discipline | `tests/support/quota.php` |
| **Three release windows as fields** | `cf_theatrical_release`, `cf_digital_release`, `cf_physical_release` — `movie-ensure.php`, `writeup-compose.php` |

**The three date fields are the landing sites.** The site already models a film's
release as three separate windows — theatrical, digital, disc — each read from
TMDB's own release-type rows rather than inferred from one date. Ingestion's job
is not to invent a new model; it is to **fill those windows earlier and from
better sources than TMDB can**. The disc window comes first, because a
distributor publishing its own street and departure dates beats a release-type
row, and because the physical window is the one no other source covers.

**Missing:** the Shopify adapter, the provenance spine, the triage inbox, the
routing rules, and the alert surface. (Streaming feed ingestion is deferred with
T2.)

## Open decisions

Three decisions remain open. All three affect the **alert surface only**; none
of them block the discovery surface, which is why discovery is the recommended
thing to build first.

1. **Departure handling** — inferred only, curated only, or hybrid (the
   `whatisleaving` question).
2. **Alert groups** — what a reader can subscribe to.
3. **Delivery provider** — how an alert reaches someone.

Smaller, still unresolved: geo-detection (`CF-IPCountry` plus a manual picker),
currency display, and the language parameter.

