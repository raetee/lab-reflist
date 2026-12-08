# Phase 0 — Plan, verification and decisions

Date: 2026-12-07. Status: **awaiting approval**. No plugin code written yet.

How this was checked: each API detail in SPEC §5 was tested with **live requests** to Europe PMC and NCBI on 2026-12-07 (results below), and compared with the official documentation. Rows marked "doc" were checked against the documentation page linked in the row.

---

## 1. API verification (SPEC §5)

Legend: ✅ as the spec says · ⚠️ works, but with a nuance worth knowing · ❌ different from the spec.

### 1.1 Europe PMC

| Spec claim | Result | Evidence / note |
|---|---|---|
| Search endpoint `…/europepmc/webservices/rest/search`, `query`, `format=json` | ✅ | Live. Response `version` 6.9. |
| `resultType` `lite` / `core` | ✅ | Live. Also `idlist`. See decision D1. |
| `pageSize` up to 1000 | ✅ | Live: `pageSize=1000` returned all 769 records in one page (731 KB). |
| `cursorMark` paging from `*` | ✅ | Live: response includes `nextCursorMark`. The last page is the one where `nextCursorMark` is missing or the same as the one sent. |
| Sort | ✅ | Live: `sort=P_PDATE_D desc` accepted and echoed. |
| `synonym` expansion | ✅ already off | Live: the request echo shows `"synonym":false` by default. The plugin will still send `synonym=false` explicitly, so the behaviour stays predictable if the default ever changes. |
| POST endpoint for long queries | ✅ | Live: `POST …/rest/searchPOST`, form-encoded (`application/x-www-form-urlencoded`), same parameters. GET refuses queries over 1,500 characters. **Plan: always use POST.** One code path, no threshold to get wrong. |
| `SRC:PPR` identifies preprints; exclude with `NOT SRC:PPR` | ✅ | Live: 1185 → 1116 hits when `NOT SRC:PPR` was added to a test query. |
| Year filter `PUB_YEAR:[YYYY TO YYYY]` | ✅ | Live. `FIRST_PDATE:[YYYY-MM-DD TO YYYY-MM-DD]` also works and gives slightly more hits (1206 vs 1185), because it uses the first (often online) publication date. **Plan:** use `PUB_YEAR`, because it matches the year printed in the citation. |
| Fetch by ID: `EXT_ID:… AND SRC:MED`, `DOI:"…"`, `PMCID:…`, OR-batched | ✅ | Live: a mixed OR of DOI, EXT_ID and PMCID returned the expected distinct records. Preprints: `EXT_ID:PPR362717` (add `AND SRC:PPR`). |
| No API key; descriptive `User-Agent` | ✅ / doc | See §1.4. |
| Author search `AUTH:"Smith J"` | ✅ | Live. Diacritics are folded: `AUTH:"Lochmüller H"` and `AUTH:"Lochmuller H"` give the same count (769). |
| ORCID `AUTHORID:"0000-…"` | ✅ | Live (315 hits for a test ORCID). |
| Affiliation `AFF:"…"` | ✅ | Live. |
| **New:** `HAS_PUBLISHED_VERSION:Y` | ✅ (not in spec) | Live: on a 36-preprint test set, 19 were `:Y` and 17 were `:N`. This is the basis of decision D2. |
| Publication types (`PUB_TYPE:"…"`) | ⚠️ | Live: `PUB_TYPE:"erratum"` and `PUB_TYPE:"Published Erratum"` return the **same** count (217,896), so matching is by word, not exact phrase. Lite records give `pubType` as one lower-case string separated by `"; "`. Plan: filter publication types **in PHP** after fetching, not in the query. |
| **Response time** | ⚠️ important | Live: a 769-record lite page took **15–19 s**. A 200-record page once took 28 s. Two test requests timed out after 40 s. See R3: the 15 s default timeout is too short. |

### 1.2 PubMed E-utilities

| Spec claim | Result | Evidence / note |
|---|---|---|
| `esearch.fcgi` with `db=pubmed`, `term`, `retmax`, `usehistory=y`, `retmode=json` | ✅ | Live. Returns `count`, `idlist`, `webenv`, `querykey` and a `querytranslation` (useful to show in the preview). |
| `retmax` limits | ⚠️ | Live: PubMed esearch returns at most the **first 9,999** records (`retstart` cannot exceed 9998). Not a problem for lists capped at ~1000. |
| Sort by publication date | ✅ | Live: `sort=pub_date` accepted. |
| POST for long terms | ✅ | Live: `POST esearch.fcgi` with form fields works. |
| `esummary` (JSON) vs `efetch` (XML) | ✅ | See decision D1. |
| `tool`, `email`, `api_key`; 3 req/s without key, 10 with | (doc) | See §1.4. |
| Author `Smith J[au]`, diacritics | ✅ | Live: `Lochmüller H[au]` and `Lochmuller H[au]` both translate to `lochmuller h[Author]` (727 hits). |
| ORCID `…[auid]` | ✅ | Live (56 hits for the same test ORCID that gave 315 in Europe PMC: a good example for the "results differ between sources" help text). |
| Affiliation `[ad]` | ✅ | Live. |
| Year `("YYYY"[dp] : "YYYY"[dp])` | ✅ | Live: translated to `2020/01/01:2024/12/31[Date - Publication]`. |
| Preprints `preprint[pt]` | ✅ | Live. In esummary a preprint has `pubtype` containing `"Preprint"` and `source` = server name (e.g. `bioRxiv`, `medRxiv`). |
| Errata / retractions | ✅ / ⚠️ | Live: `"published erratum"[pt]` works. `"retraction of publication"[pt]` returned 0 for the test topic (works in principle; the topic simply had none). As with Europe PMC, filter in PHP using the record's `pubtype`. |
| Web search URL `https://pubmed.ncbi.nlm.nih.gov/?term=…` | (doc) | See §1.4. |

### 1.3 Other details from SPEC §4

| Spec claim | Result | Note |
|---|---|---|
| DOI case | ⚠️ | Europe PMC returns DOIs in **lower case** (`10.1056/nejmoa2002276`). PubMed returns mixed case (`10.1056/NEJMoa2002276`). DOIs are case-insensitive, so the plugin will compare and de-duplicate them in lower case, and display them as the source gives them. |
| Publication dates | ⚠️ | The same paper can have different dates in each source (Europe PMC `firstPublicationDate` 2020-11-01, PubMed `sortpubdate` 2020/11/12). The year is what matters for display; sort order inside a year may differ slightly between sources. |

### 1.4 Documentation checks (URLs, policies, WordPress tooling)

**Caveat:** europepmc.org's documentation pages (RestfulWebService, searchsyntax) sit behind a Cloudflare bot check, and NCBI's E-utilities book (NBK25497/25499/25500) sits behind a reCAPTCHA. Neither could be read automatically, and I did not try to get past them. The Europe PMC and E-utilities rows above therefore rely on **live API behaviour**. The rows marked "please confirm" need a quick look in a normal browser.

| Item | Result | Source |
|---|---|---|
| Europe PMC `pageSize` maximum | ✅ 1000 (1001 returns "Valid size is between 1 and 1000") | live |
| Europe PMC GET query length | ⚠️ GET refuses queries over **1,500 characters**, so `searchPOST` above that is required, not optional | live error message |
| Europe PMC sort field names | ⚠️ `P_PDATE_D desc/asc` and `FIRST_PDATE_D desc` work; `FIRST_PDATE desc` fails with a misleading "temporarily unavailable" error | live |
| Europe PMC terms / rate limits | ✅ No numeric limit. Heavy use that harms the service can be blocked. | https://www.ebi.ac.uk/about/terms-of-use |
| EMBL-EBI privacy notice | ✅ | https://www.ebi.ac.uk/data-protection/privacy-notice/embl-ebi-public-website/ |
| Europe PMC privacy notice | please confirm | https://europepmc.org/PrivacyNotice |
| Europe PMC article URL `/article/{SRC}/{ID}` and `/search?query=` | please confirm (site blocks automated requests) | — |
| E-utilities `tool`/`email`, 3 req/s vs 10 req/s with `api_key` | please confirm (book blocked). Plan follows the spec. | NBK25497 |
| esummary `version=2.0` | ✅ accepted, but the JSON header still says `"version":"0.3"`, so don't validate on it | live |
| PubMed sort | ✅ `pub_date` (a space also works; `pubdate` doesn't) | live |
| PubMed `[auid]` | ✅ "Author Identifier": ORCID, ISNI, VIAF | https://pubmed.ncbi.nlm.nih.gov/help/ |
| PubMed `[dp]` ranges | ✅ The help page documents `2000:2010[dp]`; the spec's `("2020"[dp] : "2024"[dp])` also works (live). Plan uses the documented form. | help page + live |
| PubMed retraction type name | ❌ The help page lists **"Retraction Notice"**[pt], not "Retraction of Publication". "Published Erratum" and "Retracted Publication" are listed as the spec says. | help page |
| NCBI/NLM policies | ✅ Disclaimer https://pubmed.ncbi.nlm.nih.gov/disclaimer/ · Web policies https://www.nlm.nih.gov/web_policies.html · Privacy https://www.nlm.nih.gov/privacy.html | help page |
| Block API version | ✅ apiVersion 3 is current. WP 7.1 always iframes the editor, so the block must work in an iframe (a server-rendered block does). | developer.wordpress.org block-api-versions |
| ServerSideRender | ⚠️ The default export is deprecated. Use the named `ServerSideRender` export or the `useServerSideRender` hook. The docs call it a fallback mechanism, but it is still supported. | packages-server-side-render |
| Block registration | ⚠️ `register_block_type( folder )` is still valid for a single block. Since WP 6.8 the docs prefer `wp_register_block_types_from_metadata_collection()` for many blocks. `editorScript` can be a handle registered with `wp_register_script`, so no build is needed. | block-metadata, registration-of-a-block |
| Plugin Check action | ✅ `wordpress/plugin-check-action@v1`, actively maintained | github.com/WordPress/plugin-check-action |
| Playground CLI | ✅ `@wp-playground/cli`; `server --auto-mount`; `start` auto-mounts by default | developer.wordpress.org/playground |
| Outbound HTTP in Playground | ✅ Blueprint `features.networking` defaults to **true** and routes `wp_safe_remote_*` through `fetch()`. No CLI flag is needed. Still to confirm in Phase 1: EBI/NCBI must allow cross-origin requests, or Playground's proxy must handle them. | blueprints/data-format |
| Current WordPress | ✅ **7.1.5** (18 Nov 2026). WP recommends PHP 8.3+; our 8.1 minimum is fine. "Last ~3 majors" means WP 6.8, 6.9 and 7.x, so `Requires at least: 6.8`. | wordpress.org/download/releases |
| "External services" readme section | ⚠️ The rule is in the plugin handbook's common issues ("undocumented use of a 3rd-party service"): explain what is sent and when, and link the service, its terms and its privacy policy. The heading itself is convention, not a mandated name. | developer.wordpress.org/plugins/wordpress-org/common-issues/#undocumented-3rd-party |
| Requires PHP / Requires at least | ⚠️ Read from the **main plugin file** header (since WP 5.8), not readme.txt. Put them in both. | handbook |

---

## 2. Decisions (SPEC §11)

### D1. Europe PMC `lite`; PubMed `esummary`

**Europe PMC: use `resultType=lite`.**
- Lite has everything a Vancouver citation needs: the **full** `authorString` (tested with a 50-author paper, no truncation), `title`, `journalTitle` (already the NLM abbreviation, e.g. "N Engl J Med"), `journalVolume`, `issue`, `pageInfo`, `pubYear`, `firstPublicationDate`, `doi`, `pmid`, `pmcid`, `pubType`, `isOpenAccess`, `citedByCount`. For preprints it adds the server name (`bookOrReportDetails.publisher`, e.g. "bioRxiv") and `versionNumber`.
- `core` is **about 100× larger** per record (one test record: 1.5 KB lite vs 130 KB core, because core includes abstracts, MeSH terms, grants and full-text links). For a 1,000-record list that is ~1 MB lite vs tens of MB core, which would be slower and could exceed host memory limits.
- What lite lacks: individual author objects (ORCID, full first names), affiliations, and the preprint → published-version link. The plugin doesn't need the first two for v1. The plugin gets the preprint information another way (D2).
- Splitting `authorString` on `", "` is reliable for the "Surname Initials" form. Collective authors (e.g. "EURO-NMD Consortium") stay one item.

**PubMed: use `esummary` (JSON, `version=2.0`) in batches of 200 IDs (POST).**
- Live test: esummary gives authors as "Surname Initials" (`authors[].name`, 50 of 50 returned), `source` (journal abbreviation), `fulljournalname`, `volume`, `issue`, `pages`, `elocationid`, `sortpubdate`, `pubtype[]`, and `articleids[]` containing `doi`, `pmc` and `pubmed`.
- It also gives preprint links: `references[]` entries with `reftype: "Update in"` and the published paper's `pmid` (verified on three medRxiv preprints).
- `efetch` XML was ~75 KB per record in the test (abstracts, MeSH, full author affiliations), which is far more than needed. It also needs XML parsing, which is more code to maintain.

### D2. How preprint → published linking is detected

- **Europe PMC:** to **hide preprints that have since been published** (default on), the plugin adds `NOT (SRC:PPR AND HAS_PUBLISHED_VERSION:Y)` to the query. Europe PMC does the work on the server side, and the result is exact. Verified live.
  - If the user turns hiding **off**, a "published version" link is wanted for those preprints. The plugin then makes **one extra small request** for `(<query>) AND SRC:PPR AND HAS_PUBLISHED_VERSION:Y` with `resultType=core`. In core, `commentCorrectionList` contains `{type: "Preprint of", source: "MED", id: "<PMID>"}`, verified live. These are usually few records, so core's size isn't a problem.
- **PubMed:** esummary `references[]` with `reftype = "Update in"` gives the published PMID. Hiding is done in PHP after fetching.
- **Fallback for both sources:** after fetching, de-duplicate by lower-case DOI, then by normalised title (lower case, diacritics and punctuation removed) + year ±1. When a preprint and a journal article match, the journal article wins. The help text will explain that this fallback catches most, but not all, cases.

### D3. Stored results in post meta (not a custom table)

- A normalised record is ~0.5–1 KB. A 1,000-record list is therefore ~0.5–1 MB in one meta value (`labrl_results`). MySQL `LONGTEXT` holds 4 GB, and common `max_allowed_packet` settings (16–64 MB) are well above this.
- Post meta is never autoloaded, so it costs nothing on pages that don't show the list. Rendering reads it only when the HTML transient is missing.
- No custom table means no schema migrations, no `dbDelta`, no direct `$wpdb` queries, and simpler uninstall and multisite support. That fits the "maintainable by non-specialists" goal.
- Three separate meta keys: `labrl_results` (records, JSON-encoded, not PHP-serialised), `labrl_results_meta` (timestamp, hit count, query hash) and `labrl_status` (last error, failure count, next attempt). So status updates never rewrite the large record blob.
- **Caveat:** post **revisions** must not copy these keys. Only the user-edited settings are revisioned.
- Revisit this only if lists of more than ~5,000 records become a real requirement.

### D4. The block can be built without a build step

- Plain JavaScript using WordPress's global packages (`wp.blocks`, `wp.element` via `createElement`, `wp.blockEditor` `InspectorControls`, `wp.components`, `wp.serverSideRender`, `wp.i18n`, `wp.apiFetch`) needs no JSX and no bundler. Use the **named** `ServerSideRender` export, which falls back to the default export on WP 6.8, because the docs have deprecated the default export.
- `block.json` (apiVersion 3) names `editorScript: "file:./index.js"`, and an `index.asset.php` written by hand lists the dependencies (`wp-blocks`, `wp-element`, …) and a version. PHP registers it with `register_block_type( __DIR__ . '/assets/block' )` and a `render_callback` that calls the same renderer as the shortcode.
- The list picker gets the lists from a small plugin REST route (`lab-reflist/v1/lists`, requires `edit_posts`), because the post type itself has `show_in_rest => false`.
- Cost: the code is a bit more verbose without JSX (~150 lines). It's acceptable for one sidebar panel and avoids Node.js tooling in the maintenance path.

### D5. What to defer from v1 (over-engineering review)

Each optional feature reviewed. Verdicts: **keep**, **simplify** or **defer**. Everything deferred is self-contained and can be added later without redesign.

1. **Diff summary in the preview** ("4 new, 1 no longer matched"). It only compares two sets of IDs, so it costs little. (keep, counts only, no itemised list)
2. **Open-access badge and citation count.** Both are in the lite data, so they cost little. **Keep** but off by default, as in the spec.
3. **Per-user REST rate limiting.** Replace with a simple per-user transient lock ("one preview at a time, 1 per 5 s"). That is enough to stop accidental hammering. (simplify)
4. **Configurable roles for the capability in Settings.** Default to Administrators + Editors. Labs with other needs can use a role editor plugin. _Suggest deferring to v1.1._ (defer)
5. **"Last N years" rolling window** in addition to from/to. Keep from/to in v1. "Last N years" is a small addition later. (defer, optional)
6. **Exponential backoff per list** in the cron. Keep a simple version: after each consecutive failure, double the wait, capped at 7 days. That's ~10 lines. (keep, simple)
7. **Template override + four filters.** Keep the template override and **two** filters (per-record data, per-reference HTML). Add others when someone asks. (simplify)
8. **Diagnostics panel.** Keep it small: versions, `DISABLE_WP_CRON`, next cron run, last error per source. (keep)
9. **Multisite network activation.** Per-site lists work naturally with a CPT. On network activation, create capabilities on each site lazily (on first admin load) instead of looping through all sites. (keep, simple)
10. **Duplicate row action.** Cheap with the CPT. (keep)

---

## 3. Architecture

### 3.1 Data flow

```
         ┌──────────── admin (Phase 2) ────────────┐
Editor → │ Edit screen ── Test query ─► REST preview │
         │      │ save                     │        │
         └──────┼──────────────────────────┼────────┘
                ▼                          ▼
         Refresh\Refresher  ◄──── Cron\Runner (hourly; due lists only, lock)
                │  1. Source->search(query + year/preprint clauses)
                │  2. Source->fetch_by_ids(always-include)
                │  3. Pipeline: merge → exclude IDs → pub-type filter
                │               → preprint hide → dedup → sort → cap
                ▼
         Storage\ResultStore  (post meta: results / results_meta / status)
                │   success only: a failure writes status, never results
                ▼
         Render\Renderer ── template ── Cache\HtmlCache (transient)
                ▲                               │
   [lab_reflist] shortcode / block ─────────────┘   (no HTTP, ever)
```

### 3.2 Key types

- `Record`: a small value class with the normalised fields from SPEC §4 and `to_array()` / `from_array()` for storage. A typed object, not a loose array, so mistakes show up in PHPStan.
- `SearchResult`: `records[]`, `total_hits`, `query_sent`, `warnings[]`.
- `SourceInterface`:
  - `id(): string` (`europepmc`, `pubmed`), `label(): string`
  - `search( string $query, SearchOptions $opts ): SearchResult`
  - `fetch_by_ids( Identifier[] $ids ): SearchResult`
  - `build_query( string $user_query, SearchOptions $opts ): string`: adds the year and preprint clauses. Kept separate so it can be unit-tested and shown in the preview.
  - `build_web_search_url( string $full_query ): string`
  - `syntax(): QuerySyntax`: field tags used by the query helper (author, ORCID, affiliation, title/abstract, year).
  - `publication_types(): array`: the vocabulary for the exclude multi-select.
- `Http\Client`: the only class that calls `wp_safe_remote_get/post`. It handles the User-Agent, timeout, retries with backoff on 429/5xx, throttling (PubMed) and JSON validation. Sources receive it in their constructor, so tests can replace it with a fake that returns fixture files.
- `Identifier`: parses a line of the include/exclude box (`PMID`, `PMCxxxx`, `10.xxxx/…`, `PPRxxxx`, optional `# comment`) into a type and value.
- `ListSettings`: reads and writes a list's settings (meta) with defaults and sanitisation in one place.

### 3.3 File layout

```
lab-reflist/
├── lab-reflist.php              # headers, constants, autoloader, Plugin::boot()
├── uninstall.php
├── readme.txt  README.md  CHANGELOG.md  CLAUDE.md  SPEC.md  LICENSE
├── blueprint.json
├── composer.json  phpcs.xml.dist  phpstan.neon.dist  phpunit.xml.dist  .distignore  .gitattributes  .gitignore
├── docs/phase0-plan.md
├── includes/
│   ├── Autoloader.php
│   ├── Plugin.php               # wires hooks; the only place add_action/add_filter live, apart from Admin/
│   ├── Activator.php            # capabilities, cron schedule; Deactivator via same class
│   ├── Model/        Record.php  Identifier.php  ListSettings.php  SearchOptions.php  SearchResult.php
│   ├── Http/         Client.php  HttpError.php
│   ├── Sources/      SourceInterface.php  SourceRegistry.php  EuropePmcSource.php  PubMedSource.php
│   │                 EuropePmcNormaliser.php  PubMedNormaliser.php
│   ├── Refresh/      Refresher.php  Pipeline.php  Deduplicator.php
│   ├── Storage/      ResultStore.php
│   ├── Cache/        HtmlCache.php
│   ├── Cron/         Runner.php
│   ├── Render/       Renderer.php  CitationFormatter.php  AuthorHighlighter.php  TemplateLoader.php
│   ├── Frontend/     Shortcode.php  ShortcodeAtts.php
│   ├── Block/        Block.php
│   ├── Rest/         PreviewController.php  ListsController.php  RefreshController.php
│   ├── Admin/        Menu.php  PostType.php  ListTable.php  MetaBoxes.php  SettingsPage.php  HelpPage.php
│   │                 QueryHelper.php  Notices.php
│   └── Support/      Text.php (diacritic folding, title cleanup)  Options.php
├── templates/        list.php  reference.php
├── assets/
│   ├── css/          frontend.css  admin.css
│   ├── js/           admin.js   (vanilla JS: preview, exclude, copy shortcode, query helper)
│   └── block/        block.json  index.js  index.asset.php
├── languages/        lab-reflist.pot
├── tests/
│   ├── bootstrap.php
│   ├── unit/         (mirrors includes/)
│   └── fixtures/     europepmc/*.json  pubmed/*.json  README.md
└── .github/workflows/ ci.yml  release.yml
```

Differences from SPEC §9: adds `Model/`, `Http/`, `Refresh/`, `Storage/`, `Frontend/`, `Support/` and `docs/`. These are small, single-purpose folders that keep each class short.

---

## 4. Test strategy

| Layer | What | How | Where it runs |
|---|---|---|---|
| Unit (pure PHP) | Normalisers (EPMC lite, EPMC core preprint links, PubMed esummary), `Identifier` parsing, `build_query` (year/preprint clauses, both syntaxes), query-helper output (both syntaxes), dedup, pub-type filter, sort/cap, citation formatting (missing volume/issue/pages, preprints, et al., terminal full stop, entity decoding), author highlighting (case + diacritics), view settings (slugs, year filter, defaults) | PHPUnit 10 | GitHub Actions, PHP 8.1–8.4 |
| Unit (touching WP functions) | `Http\Client` retries/backoff and "failure keeps old results", `Refresher` state transitions, `HtmlCache` key composition, `Cron\Runner` due-list selection and lock | PHPUnit + **Brain Monkey** (fakes WP functions such as `wp_safe_remote_get`, `get_post_meta`, `set_transient`) | GitHub Actions |
| Fixtures | Real responses saved from live APIs, trimmed to a few records each: normal article, online-first (no volume/pages), 50-author paper, collective author, preprint with and without published version, erratum, record with HTML in title, diacritics in names, PubMed preprint with "Update in" | Saved once with a documented command; never hand-edited | `tests/fixtures/` |
| Static | WPCS (PHPCS), PHPStan level 6 with WP stubs | Composer dev tools | GitHub Actions |
| Packaging | Plugin Check (`wordpress/plugin-check-action`) on the built plugin directory | GitHub Action | GitHub Actions |
| Manual / integration | Click-through checklist per phase in Playground (blueprint creates demo lists). Phase 3 adds a "network off" check: block outbound HTTP with `pre_http_request` and confirm pages still render. | `npx @wp-playground/cli` | Developer's PC |
| Performance (criterion 4) | Render a 200-record fixture list; assert the `pre_http_request` filter is never hit and time is under a threshold | Unit test + manual Query Monitor check on staging | CI + staging |

Integration tests against a real WordPress install (`wp-env` / WP test suite) are **not** proposed for v1. They would need Docker locally, and the unit + Playground combination covers the risk at much lower cost. They can be added to CI later.

---

## 5. Recommended changes to the spec

| # | Section | Change | Why |
|---|---|---|---|
| R1 | §0 | Node.js must be installed (it isn't on PATH now). PHP/Composer stay off the PC. | The Playground CLI needs Node. |
| R2 | §0 | Git needs a name and email before the first commit. | Not set on this PC. |
| R3 | §3.5, §5.3 | Default HTTP timeout **30 s** (not 15 s). Europe PMC page size 1000. | Live tests took 15–28 s per page. |
| R4 | §3.3, §6.3 | "Refresh on save" runs **right after** the save, from the edit screen (a REST call with a spinner), not inside the save request itself. If it fails or times out, a one-off cron event takes over. | A 1,000-record refresh can take 30–60 s, longer than typical PHP time limits (30 s) and long enough that the browser may give up on the save. The save itself must never fail because an API is slow. |
| R5 | §3.2 | Publication-type exclusion is applied in PHP, using each source's own type names. Defaults: Europe PMC `published erratum`, `retraction of publication`; PubMed `Published Erratum`, `Retraction Notice` (PubMed's current name; older records may still say `Retraction of Publication`, so match both). Phase 1 confirms the Europe PMC lite strings from real fixtures. | Europe PMC `PUB_TYPE:` matches words, not exact phrases (live test). The PubMed help page lists "Retraction Notice". |
| R6 | §3.2 | Clarify: retracted papers (`Retracted Publication`) are **shown** by default but could be offered as an option. Only retraction *notices* are excluded. | The spec's "retraction notices" wording is right, but editors may expect retracted papers to disappear too. |
| R7 | §5.1 | Use `HAS_PUBLISHED_VERSION` for preprint hiding (D2). | Exact, server-side, verified. |
| R8 | §3.1 | Defer configurable capability roles to v1.1 (D5.4). | Less settings UI and fewer edge cases. |
| R9 | §7.3 | Reduce the required filters to two for v1 (D5.7). | Every public hook is a long-term compatibility promise. |
| R10 | §3.2 | Slug: store it as the post's `post_name` (WordPress already guarantees uniqueness per post type) instead of a separate meta field. | Less code; core handles uniqueness and suggestions. |
| R11 | §4 | Store DOIs in lower case for matching; keep the original case for display. | Sources differ in DOI case. |
| R12 | §8.1 | Today that means `Requires at least: 6.8`, `Tested up to: 7.1`, `Requires PHP: 8.1`, in the main plugin header **and** readme.txt. Re-check at release. | Current stable is 7.1.5. WP reads the requirements from the plugin header. |
| R13 | §5.1 | Always use Europe PMC `searchPOST`. Sort with `P_PDATE_D`, not `FIRST_PDATE`. | GET refuses queries over 1,500 characters; `FIRST_PDATE desc` fails. |
| R14 | §3.2 | PubMed's retraction-notice type is now "Retraction Notice". | PubMed help page. |

---

## 6. Questions for the developer

1. **Git identity:** what name and email should commits use? (Your GitHub "noreply" address keeps your real email out of public history.) May I set it for this repository only?
2. **Node.js:** can you install Node.js LTS (needed for Playground from Phase 1)? I'll give you the one-line command.
3. **Plugin name:** keep "Lab Reflist" / `lab-reflist` for now? I can check the slug on WordPress.org at release time.
4. **GitHub repository:** will you create it (public or private)? CI runs on push, so it is needed in Phase 1. Plugin Check and the Actions minutes are free for public repos; private repos have a monthly free allowance.
5. **The `team` list:** can you share its current query (and the live page URL) now, so I can save real fixtures from it in Phase 1? I'll only read the public page, never change it.
6. **Refresh on save (R4):** OK to run the refresh straight after saving (with a spinner) instead of inside the save?
7. **Deferrals (D5):** happy with the defer/simplify list, especially configurable roles (R8) and fewer filters (R9)?
8. **Licence holder:** whose name goes in the GPL copyright line: yours, the lab's, or the institution's?

---

## 7. Decisions confirmed by the developer (2026-12-07)

Name "Lab Reflist" kept. Public GitHub repo `raetee/lab-reflist`. Copyright holder: raetee. Refresh straight after save, with a spinner (R4). Deferral list (D5) accepted.

## 8. Findings during Phase 1 (2026-12-07)

1. **PubMed silently drops unknown terms.** `zzyzxqwv q[au]` was searched as `q[Author]` and gave 13 unrelated hits. The plugin turns `errorlist.phrasesnotfound` into a visible warning. Phase 2 should show it prominently in the preview, and Phase 3 should decide whether a refresh with this warning may replace stored results. Suggestion: no, keep the old results and flag the list.
2. **NCBI error bodies are invalid JSON** (raw line breaks inside strings). The decoder now tolerates this.
3. **A plain PubMed name search also matches investigators.** `lochmuller h` becomes `lochmuller h[Author] OR lochmuller h[Investigator]` (750 hits vs 727 for `[au]`). Help text should recommend `[au]`.
4. **The reference page's order is not "publication date, newest first".** Verified: the old plugin's 11 items are exactly PubMed's default order (`sort=most+recent`, i.e. newest added to PubMed first), not `sort=pub_date`. `pub_date` puts a 2027-dated paper and an older online-first paper first. To consider in Phase 3: offer "date added" as a sort option for PubMed lists, or accept the difference.
5. **Europe PMC lags PubMed for new PMCIDs** by days to weeks. **Europe PMC fills article numbers** (e.g. `966`, `ddag102`) where PubMed's `pages` is empty, so Europe PMC citations are slightly more complete.
6. **Titles can contain a literal `<`** after entity decoding (e.g. "2-&lt;4-Year-Old Boys" becomes "2-<4-Year-Old"). Phase 3 rendering must keep this text when sanitising (a test case exists in the 2026 fixture).
7. **Speed in Playground:** Europe PMC 17 s for 11 records (the server is slow even for small pages); PubMed 2 s.
8. **The old plugin's markup** (for comparison in Phase 5): `<p><b>Authors <i>et al.</i>.</b> Title. <i>Journal.</i> 2026.12 (1) <a>PMID:…</a></p>`. It has stray punctuation, no DOI links, and the volume is glued to the year.

## 9. Phase 2 notes (2026-12-07)

1. **Storage.** A list's settings are one array in post meta `_labrl_list`, registered with `revisions_enabled`, so WordPress saves a revision when only the settings change and restores them with the revision. The revision screen shows a "List settings" diff (filter `wp_get_revision_ui_diff`). The slug is the post's `post_name`, kept unique among lists even for drafts.
2. **Stored results** use `_labrl_results`, `_labrl_results_meta` and `_labrl_status` (Storage\ResultStore). Nothing writes them until Phase 3; the preview's diff and the list table read them.
3. **Capability.** `manage_labrl_lists`, granted to Administrators and Editors on activation, or on the first admin page load of a site that has not been set up (multisite). Every CPT capability maps to it. Settings need `manage_options`.
4. **Roles setting deferred** to v1.1 (agreed in Phase 0). The "Clear all caches" button and "last cron run / last API error per source" in diagnostics come with the cache and cron in Phase 3.
5. **Preview timing.** Europe PMC took 33 s for an 11-result preview in Playground (one search page plus one call for published-version links). Hosts with a 30 s PHP time limit may cut this off. Phase 3 should consider the time limit for refresh-on-save (cron runs are less affected).
6. **Publication types.** The friendly groups (errata, retraction notices, …) map to both databases' spellings (Support\PubTypes). With the default exclusions, a "lochmuller h" test list with a maximum of 11 showed 10: one of the 11 records PubMed returned was left out by the default "errata and retraction notices" filter. The current lab page (11 items) shows it.

## 10. Phase 3 notes (2026-12-07)

1. **Refresh rules** (Refresh\Refresher). One refresh per list at a time (an option-based lock that expires after 10 minutes if a request dies). Results are saved only when the fetch succeeds. The previous results are also kept, and the attempt counts as failed, when PubMed reports ignored query terms (`SearchResult::$unreliable`) or a list that had results suddenly returns none. A failure waits 15 minutes before the next automatic attempt, doubling each time, up to 7 days (Refresh\Schedule).
2. **When a list is due.** The results meta stores a fingerprint (`ListSettings::fetch_hash()`) of the settings that change *which* records are fetched. Display settings are not part of it. A list is due when it has no results, its fingerprint differs, or one interval has passed since the last success. A failing list waits for its back-off first.
3. **Cron** (Cron\Runner). There is an hourly `labrl_refresh_due` event (at most 5 lists or 120 s per run) and a one-off `labrl_refresh_list` event. Saving a list schedules a fallback one-off event 3 minutes later, in case the immediate refresh in the browser does not run. A page that shows a list with no results schedules one for now. Deactivation removes all events.
4. **WP-Cron does not run by itself in Playground CLI.** Events are scheduled correctly and the handler works when called directly (verified: the one-off event refreshed a list and the page then showed it). Playground's single PHP worker never completes WordPress's loopback request to `wp-cron.php`, so the `doing_cron` lock stays set. Test background refreshes on the staging site, and see readme.txt for low-traffic sites.
5. **Playground `--login` and logged-out tests.** `--login` signs in every request that lacks the `playground_auto_login_already_happened` cookie, so a cookie-less browser fetch loops on redirects. To see a page as a visitor, send that cookie: `curl -b "playground_auto_login_already_happened=1" http://127.0.0.1:9400/page/`.
6. **HTML cache** (Cache\HtmlCache). There is one transient per list and combination of display options (one week). The key includes a per-list and a site-wide generation number. Saving or refreshing a list, saving the settings, and "Clear all caches" increase a generation number instead of searching for transients to delete.
7. **Rendering** (Render\Renderer, `templates/list.php`). A theme can override the template with `{theme}/lab-reflist/list.php`. The filters are `labrl_record` and `labrl_reference_html`. With "Initially show" set, the rest go in a `<details>` element ("Show all (N)"), so no JavaScript is needed. Numbering continues across year headings and the split. The stylesheet is enqueued only when a list renders and the setting is on.
8. **Views** (changed 2026-12-08, replacing shortcode attribute overrides, which could conflict with the edit screen). All display settings live on the list's edit screen. A list has a default view (stored as the top-level display keys) plus up to 10 named views in `views` (each: name, slug, display options, `limit`, `years_from`/`years_to`; missing keys fall back to the default view). Highlight names and the search-link text are shared. The shortcode takes only `list` and `view`; an unknown view renders the default view, and list editors see a notice about unknown views or ignored attributes. Views never change `fetch_hash()`, so editing them never triggers a refresh. The Phase 4 block gets a list picker and a view picker. **Shared views** (added the same day) live in the `labrl_settings` option under `shared_views`, sanitised with `ListSettings::sanitize_views()` and falling back to the global display defaults. `ListSettings::resolve_view()` looks in the list's own views first, then the shared ones, so a list can override a shared view by giving its own view the same slug. Saving Settings already flushes all cached HTML.
9. **Admin.** "Refresh now" on the edit screen, and the automatic refresh after saving, use REST (`POST lab-reflist/v1/lists/{id}/refresh`) and update the status panel in place. The row action on the Reference Lists screen is a plain link (admin-post with a nonce) that shows a notice. The settings page has "Clear all caches" and diagnostics: last and next background check, plus the last success and error for each database.

## 11. Phase 4 notes (2026-12-08)

1. **Block** (Block\Block, `assets/block/`). A dynamic block registered from `block.json` (apiVersion 3), written in plain JavaScript with `wp.element.createElement` and a hand-written `index.asset.php`, so there is no build step. The editor preview uses `ServerSideRender`, and the front end calls the same code as the shortcode, so both always match. Lists are not in the core REST API, so the pickers read `GET lab-reflist/v1/lists` (permission `edit_posts`; list and view names only).
2. **Blueprints.** `tools/blueprint-demo.php` creates the demo data. `tools/build-blueprints.mjs` writes `blueprint.json` (local, activates the mounted plugin) and `.wordpress-org/blueprints/blueprint.json` (online, installs from the GitHub `main` branch, also the WordPress.org "Live preview" location). Both are left out of the ZIP.
3. **Uninstall** (`uninstall.php`, Uninstaller). Nothing is deleted unless Settings → "Delete all lists and settings" is ticked. Then it removes lists (all statuses), the capability, cron events, `labrl_` options and transients, on every site of a multisite. Tested in a throwaway Playground WordPress (`npx @wp-playground/cli php`, not the mounted site, where deleting the plugin would delete the repository).
4. **Translations.** The CI job builds the folder as it ships and runs `wp i18n make-pot`; any warning (for example a placeholder without a `translators:` comment) fails the job. Comments inside `? :` are not picked up, so translatable strings with placeholders use if/else. The `.pot` is a CI artifact and is added to `languages/` in the release ZIP; it is not committed.
5. **Release** (`.github/workflows/release.yml`). Pushing a tag `vX.Y.Z` checks that every version string matches, builds the folder with `.distignore`, adds the `.pot`, zips it and creates a GitHub pre-release with the ZIP.
6. **Accessibility pass.** All admin controls have labels; dynamic results use `role="status"`/`aria-live`; the copy button announces itself with `wp.a11y.speak`. On the front end the year heading level is a display option (Heading 2 to 6, default 3), links have names that include the paper title and "(opens in a new tab)" when relevant, and the "Show all" toggle has a visible focus ring. A heading for a year continues inside "Show all" when that year is split, so the hidden part keeps its context.
7. **Before submitting to WordPress.org** (not done in v0.1): check the slug `lab-reflist` is free, add screenshots to `.wordpress-org/`, and run Plugin Check on the release ZIP.
