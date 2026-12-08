# SPEC — "Lab Reflist" WordPress plugin

> Specification for Claude Code. Read this document in full before doing anything.
> "Lab Reflist" is a working name (slug `lab-reflist`, PHP prefix/namespace `LabReflist` / `labrl_`). It can be renamed before the first release.

---

## 0. Working agreement (read first)

- **Who you are working with.** The developer is a biomedical scientist, not a professional PHP developer. They are comfortable with computers and Boolean logic. Explain decisions in plain language. Before running a command they may not recognise, say in one line what it does and why.
- **Environment.** Windows (WSL available if needed), Git for Windows, Node.js LTS, a GitHub account, and the Claude desktop app / Claude Code. **PHP and Composer are not installed locally.** Prefer:
  - **WordPress Playground CLI** (`npx @wp-playground/cli@latest start` / `server --auto-mount`) for running and clicking through the plugin locally;
  - **GitHub Actions** for PHPCS, PHPStan, PHPUnit and Plugin Check.
  If you decide local PHP/Composer is genuinely needed, ask first and propose the simplest route (e.g. inside WSL).
- **Never touch a live website.** Testing happens in Playground, then on a staging/low-traffic site that the developer installs manually.
- **Work in phases (section 12).** Stop at the end of each phase. Summarise what was built and how to test it, then wait for approval. Make small, well-described git commits.
- **Verify, don't assume.** Section 5 lists API details from my best knowledge. Check each one against the current official documentation before relying on it, and tell me about any discrepancy.
- **Simplicity over cleverness.** This plugin must be maintainable for years by non-specialists. Use WordPress core APIs only. No runtime Composer dependencies, no frameworks, no jQuery, and no JavaScript build step unless clearly justified (see section 8.3).
- **No secrets in the repository.** API keys and contact emails are entered in the WordPress settings screen, never committed.
- In Phase 0, create a `CLAUDE.md` holding the standing conventions from this spec (coding standards, prefixes, commands, phase status), so future sessions start with context.

---

## 1. Purpose

A WordPress plugin that shows **lists of scientific references** on a research group's website, each list generated from a **saved literature-database query** (Boolean search string). It replaces the discontinued plugin *WP PubMed Reflist* (closed on WordPress.org in 2020) as a **clean, from-scratch plugin with no backward compatibility**: no legacy shortcode alias, no import of the old plugin's settings or queries. Lists will be recreated by hand in the new admin screen, and existing pages updated with the new shortcode. Do not read, depend on or reproduce any of the old plugin's code.
Core problem: PubMed and Europe PMC do not reliably disambiguate authors, so lists are defined by a **carefully written query** (author + ORCID + affiliation + keywords, etc.), refined with **manual include/exclude lists** of specific papers.

Intended first for the developer's own lab sites, but built to **WordPress.org plugin directory standards** so it can be published for other labs.

---

## 2. Scope summary

1. Any number of **reference lists**, each managed in wp-admin by multiple editors.
2. Two **data sources**, selectable per list: **Europe PMC REST API** (default) and **NCBI PubMed E-utilities**. Each list's query uses that source's native syntax.
3. **Background fetching and caching.** Front-end page views never wait for an external API.
4. Front-end output through a **shortcode** (primary) and a **dynamic block**.
5. **NLM/Vancouver-style** citations with **DOI** and **Europe PMC** links (plus PubMed link when a PMID exists), optional author highlighting, optional year headings and an optional "show all" toggle.
6. Built-in **help and query-building guidance** for editors who understand Boolean logic but have not yet written an author-disambiguating query.

Out of scope for v1: full-text retrieval, abstracts, BibTeX/RIS export, OpenAlex/ORCID/Crossref sources (but design the source layer so they could be added as further adapters later).

---

## 3. Admin: managing reference lists

### 3.1 Storage and screens

- Store lists as a **non-public custom post type** (e.g. `labrl_list`, no front-end URLs, `show_in_rest` false), with the standard WordPress list table and edit screen with meta boxes. This gives revisions, "last modified by", trash/restore and multi-user editing for free.
- Menu: top-level **"Reference Lists"** with **All Lists**, **Add New**, **Settings** and **Help**.
- List table columns: Title, Shortcode (with a copy-to-clipboard button), Source, Results count, Last refreshed, Status (OK / error with message), Author/modified.
- Row actions: Edit, **Duplicate**, **Refresh now**, Trash.
- Capability: a custom capability (e.g. `manage_labrl_lists`), granted by default to Administrators and Editors. Settings can change which roles hold it. Plugin Settings stay Administrator-only.

### 3.2 Fields per list (edit screen)

Group fields into clear meta boxes. Use sensible defaults so a new list needs only a title, slug and query.

**Identification**
- Title (human label).
- **Slug / key**: unique, lowercase, used in shortcodes. Auto-suggest it from the title, validate uniqueness, and warn when changing the slug of a list that is already in use.
- Internal notes (free text for other editors, e.g. "Excludes the other J. Smith at Toronto").

**Query**
- Source: Europe PMC (default) | PubMed.
- Query: large monospace textarea. Store it exactly as entered.
- Optional year range (from / to, or "last N years"), applied by the plugin in the correct syntax for the source. Do not ask users to edit the query for this.
- Include preprints: **yes by default**. Where the source exposes a link between a preprint and its later published version, add an option (default on) to **hide preprints that have since been published**. Research how Europe PMC represents this; if no reliable link exists, fall back to de-duplication by DOI/normalised title and say so in the help text.
- Exclude publication types: multi-select, defaulting to excluding errata/corrections and retraction notices. Use the source's own publication-type vocabulary.
- Maximum results (default 500; hard cap configurable in Settings).
- Sort: publication date, newest first (default) | oldest first.

**Manual curation** (essential for disambiguation)
- **Always exclude**: one identifier per line. Accept PMID, PMCID, DOI and Europe PMC preprint IDs (PPR…), with an optional comment after `#` (e.g. `12345678  # different J Smith`).
- **Always include**: same format; these records are fetched by ID and merged in.
- In the preview (3.3), each result has a one-click **"Exclude"** action that appends its ID to the exclude box.

**Display**
- Authors shown before "et al." (default 6; 0 = all).
- **Highlight author names**: one name form per line (e.g. `Lochmüller H`, `Lochmuller H`). Matching is case- and diacritic-insensitive. Matching names are wrapped in `<strong>`.
- Layout: numbered list (default) | bulleted list | paragraphs (one `<p>` per reference).
- Group under year headings: off by default.
- Initially show N items, with the rest in a "Show all (X)" toggle (0 = show everything). Implement with native `<details>/<summary>` so no JavaScript is needed.
- Links per reference: **DOI** (on), **Europe PMC** (on), **PubMed** (on when a PMID exists). Optional: open-access badge (off), citation count (off).
- "View full search" link: on/off, link text (default "View all on Europe PMC" or "View all on PubMed" to match the source) and target database. The link reproduces the list's query on the database's own website.

**Views** (changed 2026-12-08: replaces per-page shortcode attribute overrides)
- All display settings live on the list's edit screen; pages cannot override them. This keeps one place to look and avoids conflicting instructions.
- A list has a **default view** and up to 10 **named views** (e.g. "Home page": 5 items, no year headings). Each view has a name, a slug (suggested from the name, unique within the list, `default` reserved) and its own copy of the per-view settings: authors shown, layout, year headings, initially show, links, badges, "View full search" on/off, plus **show at most N** (0 = all) and a **year range** applied as a display filter on the stored results.
- Highlight names and the "View full search" link text are shared by all views of a list.
- All views use the list's one stored result set, so adding a view never adds a database search.
- The edit screen shows the shortcode for each view, with a copy button.
- **Shared views** (added 2026-12-08): up to 10 views defined once on the Settings page (administrators) that every list can use with the same shortcode syntax, e.g. a "Sidebar" view for each scientist's profile page. Keys a shared view never saved take the global display defaults. A list's own view wins over a shared view with the same slug. Each list's edit screen lists the shared views with their shortcodes.

**Refresh**
- Refresh interval: inherit global default (daily) | 6 h | 12 h | daily | weekly.
- Read-only status panel: last successful refresh, number of results, last error (if any), next scheduled refresh, **Refresh now** button.

### 3.3 "Test query" preview

- A **Test query** button runs the current (unsaved) query and settings through the real fetch → filter → render pipeline. It uses a REST endpoint (namespaced, nonce-protected, capability-checked, lightly rate-limited per user).
- Show: total hits reported by the source, number after filters/exclusions, the first ~25 rendered references (each with an "Exclude" action), and, when the list has saved results, a **diff summary** ("4 new, 1 no longer matched").
- Show a link **"Open this search on Europe PMC / PubMed"** so editors can inspect results in the database's own interface.
- Saving a list triggers an immediate fetch, so the cache is always warm before the shortcode is used.

### 3.4 Query helper and in-context help

The audience is intelligent but new to author-disambiguation queries. Provide:

- **A collapsible "Build an author query" helper** next to the query box. Inputs: surname, initials, optional full first name, name variants (e.g. with/without umlaut), optional ORCID iD, optional affiliation keywords (institutions, cities), optional topic keywords, optional start year. It generates a suggested query **in the selected source's syntax**, which the user can insert and then edit. It never silently overwrites an existing query.
- **Inline help** (contextual help tab and/or a "Help" admin page) explaining, with copyable examples for **both** syntaxes:
  - basic author search (`AUTH:"Smith J"` in Europe PMC; `Smith J[au]` in PubMed) and full-name forms;
  - ORCID-based search (Europe PMC `AUTHORID:"0000-0000-0000-0000"`; PubMed `0000-0000-0000-0000[auid]`) and its limitation: it only finds papers linked to that ORCID record;
  - combining name + affiliation (`AFF:` / `[ad]`), with the caveat that older records may carry affiliations only for the first author, and that people move institutions;
  - combining ORCID **OR** (name AND affiliation) to maximise recall while keeping precision;
  - diacritics and name variants;
  - adding topic keywords to separate namesakes in different fields;
  - why manual exclusions exist and when to use them;
  - why results can differ slightly between Europe PMC and PubMed (Europe PMC also indexes preprints and other sources).
  Verify every syntax example against current official documentation before including it.
- Field-level help text under each setting (one sentence, plain language).

### 3.5 Global settings page (Administrators)

- Contact email (sent to APIs as good-citizen identification; NCBI E-utilities expects `tool` and `email` parameters). Default: site admin email, editable.
- NCBI API key (optional; raises the PubMed rate limit). Mask it in the UI.
- Default refresh interval; maximum results cap; HTTP timeout.
- Default display options for new lists, and the shared views (section 3.2).
- Which roles may manage lists.
- "Delete all plugin data on uninstall" (default off, so data survives a reinstall).
- A "Clear all caches" button and a small diagnostics panel: PHP/WP versions, last cron run, whether WP-Cron is disabled (`DISABLE_WP_CRON`), last API error per source.

---

## 4. Data model (normalised record)

Both sources map to one internal record format. Suggested fields:

`uid` (e.g. `MED:12345678`, `PPR:PPR123456`), `source_db`, `pmid`, `pmcid`, `doi`, `title` (limited safe HTML), `authors` (ordered list of display names "Surname Initials"; keep full names/ORCIDs if available), `author_string`, `journal_abbrev`, `journal_full`, `year`, `volume`, `issue`, `pages` (or article number), `pub_date` (ISO, for sorting), `pub_types`, `is_preprint`, `preprint_server`, `published_version_uid` (if known), `is_open_access`, `cited_by_count`, `urls` (doi, europepmc, pubmed).

URL patterns (verify): Europe PMC `https://europepmc.org/article/{SRC}/{ID}` (e.g. `MED/12345678`, `PPR/PPR123456`); PubMed `https://pubmed.ncbi.nlm.nih.gov/{PMID}/`; DOI `https://doi.org/{DOI}`. **Records from the PubMed source also get a Europe PMC link** (`/article/MED/{PMID}`).

---

## 5. Data sources

Implement a small interface, e.g. `SourceInterface` with `search( query, options ): Result`, `fetch_by_ids( ids ): Result`, `build_web_search_url( query ): string`, `syntax_help(): array`, `name()`. Add `EuropePmcSource` and `PubMedSource`. A future `OpenAlexSource` must be possible without touching rendering or caching.

### 5.1 Europe PMC (default) — verify all details

- REST search endpoint: `https://www.ebi.ac.uk/europepmc/webservices/rest/search` with `query`, `format=json`, `resultType` (`lite` is probably enough; use `core` only if needed for full author lists/ORCIDs/affiliations or preprint-version links, and justify the choice), `pageSize` (large, e.g. up to 1000), `cursorMark` paging starting from `*`, and sort. Check whether `synonym` expansion should be off for predictable author searches.
- Long queries: check whether a POST search endpoint exists and use it above a URL-length threshold.
- Preprints: `SRC:PPR` identifies them; to exclude, the plugin appends `NOT SRC:PPR`.
- Year filter: `PUB_YEAR:[YYYY TO YYYY]` (verify) or `FIRST_PDATE` ranges.
- Fetch by ID: `EXT_ID:… AND SRC:MED`, `DOI:"…"`, `PMCID:…`, batched with OR.
- No API key needed. Send a descriptive `User-Agent` with plugin name/version, site URL and contact email.

### 5.2 PubMed E-utilities — verify all details

- `esearch.fcgi` (db=pubmed, term, retmax, `usehistory=y`, sort by publication date) → `esummary.fcgi` (JSON) or `efetch.fcgi` (XML) in batches (e.g. 200 IDs). Choose whichever reliably gives authors, journal abbreviation, volume, issue, pages, DOI, PMCID and publication types, and justify the choice.
- Always send `tool` and `email`; send `api_key` if configured. Respect the rate limits (3 requests/s without a key, 10 with one), with a simple throttle between calls in a single refresh.
- Year filter via `("YYYY"[dp] : "YYYY"[dp])`; preprints via the `preprint[pt]` publication type (verify).
- Web search URL: `https://pubmed.ncbi.nlm.nih.gov/?term=…`.

### 5.3 HTTP behaviour (both sources)

- Use `wp_safe_remote_get` / `wp_safe_remote_post` with a configurable timeout (default 15 s).
- Validate status codes and JSON/XML structure. Treat partial or malformed responses as failures.
- On HTTP 429/5xx: limited retries with backoff within one refresh, then record the error and keep the previous results.
- **A failed refresh must never replace good results with nothing.**

---

## 6. Fetching, caching and scheduling (performance-critical)

Design goal: **a front-end page view never makes an external HTTP request** and adds negligible time.

1. **Stored results ("last known good").** After each successful refresh, store the normalised records for the list (post meta of the list post, not autoloaded) together with a timestamp, hit count and a hash of the query + filter settings. This copy is permanent and is the source of truth for rendering.
2. **Rendered-HTML cache.** Cache the rendered HTML in a transient keyed by list ID + display settings hash + plugin version + locale. Rebuild it from the stored results when missing. Transients may vanish at any time (object caches); the stored results never do.
3. **Refresh triggers:**
   - on saving a list (synchronous, in admin, with a spinner/notice);
   - "Refresh now" (row action / edit screen);
   - scheduled background refresh: one recurring WP-Cron event (e.g. hourly) that refreshes **only lists whose interval has elapsed**, a few per run, with a lock (transient-based) to prevent overlapping runs and exponential backoff for repeatedly failing lists.
4. **Cold cache on the front end** (e.g. right after installation or migration): render nothing for visitors (or an HTML comment), show a short notice to logged-in list managers, and schedule an immediate single refresh event. Never fetch synchronously during a visitor's page view.
5. Add a readme note: WP-Cron only runs when the site receives visits; low-traffic sites can trigger `wp-cron.php` from a real server cron.
6. Clear the relevant caches when a list or the global display settings change, and on plugin upgrade (version in the cache key).
7. Load front-end CSS **only on pages that render a list**. No front-end JavaScript.
8. Uninstall (`uninstall.php`): unschedule events; if "delete data on uninstall" is enabled, remove the CPT posts, meta, options and transients.

---

## 7. Front-end output

### 7.1 Shortcode (primary)

```
[lab_reflist list="team"]
```
The shortcode tag `lab_reflist` is fixed (prefixed to avoid clashes with other plugins). The `list` value is the user-defined slug of a saved list (section 3.2), i.e. the label for one particular query's output; `team` is only an example.

One optional attribute, `view`, picks a named view of the list, or a shared view (section 3.2): `[lab_reflist list="team" view="home-page"]`. Without it the default view is shown. An unknown view shows the default view, with a notice for logged-in list managers. There are no other display attributes (changed 2026-12-08); any other attribute is ignored, and list managers see a notice saying the display is set in the list's views.

Must work inside page-builder text/HTML modules (Beaver Builder in particular), classic editor and block editor.

### 7.2 Dynamic block

A server-rendered block (`block.json`, apiVersion 3) with a list picker and a view picker in the sidebar (no display overrides), rendering through the same PHP renderer as the shortcode. Prefer plain JavaScript using WordPress's global packages (no build step). If a build step proves necessary, use `@wordpress/scripts`, commit the built files, and document the rebuild command.

### 7.3 Citation format (NLM/Vancouver style)

```
Smith J, Jones AB, Lochmüller H, et al. Title of the article. J Neuromuscul Dis. 2025;12(3):456-468.  DOI · Europe PMC · PubMed
```
- Authors in "Surname Initials" form, comma-separated, truncated with *et al.* per setting; highlighted names in `<strong>`.
- Title as returned. Keep only safe inline tags (`i, em, b, strong, sub, sup`) through `wp_kses`; decode entities correctly; ensure a single terminal full stop.
- Journal abbreviation in italics; then `Year;Vol(Issue):Pages.`, gracefully omitting missing parts (no stray punctuation). Online-first articles without volume/pages show year (and article number if present).
- Preprints: a "Preprint" label and the server name (e.g. *bioRxiv*), plus "published version" link if known and the preprint is shown.
- Links: short text labels, each with an accessible name (e.g. visually hidden "for: [title]" or `aria-label`). Open in the same tab unless a setting says otherwise.
- Markup: semantic `<ol>/<ul>` (or `<p>` items), BEM-style classes (e.g. `labrl-list`, `labrl-ref`, `labrl-ref__authors`, `labrl-ref__title`, `labrl-ref__journal`, `labrl-ref__links`, `labrl-year-heading`), and a wrapper with `data-list` attribute. Minimal default stylesheet (a few hundred bytes) that is easy to override or disable in Settings.
- **Template override.** Rendering uses a template file in the plugin (`templates/…`) that a theme can override by copying it to `/{theme}/lab-reflist/…`. Also provide filters: per-record data, per-reference HTML, list wrapper HTML and the author-name formatter.

---

## 8. Engineering standards

### 8.1 Compatibility
- PHP **8.1+** (test on 8.1 through the newest stable). WordPress: support the last ~3 major versions; set "Tested up to" to the current stable release at release time.
- Works on single sites and multisite (per-site lists; network activation supported).
- No PHP notices, warnings or deprecations with `WP_DEBUG` on.
- Translation-ready: text domain = slug, all strings wrapped, `.pot` generated.

### 8.2 Code quality
- Namespaced classes under `LabReflist\`, with a small built-in PSR-4 autoloader (no runtime Composer). Unique prefix for every global (options, meta keys, hooks, CPT, REST namespace, handles).
- Clear separation: `Admin/`, `Sources/`, `Cache/`, `Render/`, `Rest/`, `Cron/`, `Block/`.
- **WordPress Coding Standards** (PHPCS with WPCS), **PHPStan** (with WordPress stubs) at a reasonable level, and **PHPUnit** unit tests for the parts that do not need WordPress: source response parsing (using saved JSON/XML **fixtures** of real API responses), normalisation, citation formatting, author highlighting, ID-list parsing, query-helper output for both syntaxes, view settings sanitising. Use Brain Monkey or similar for unit tests that touch WP functions.
- Security: sanitise all input, escape all output (late escaping), nonces on every form/action, capability checks on every admin page, action and REST route, `$wpdb` only with prepared statements (avoid direct DB access where core APIs suffice).
- Accessibility: proper labels, keyboard-operable admin UI, visible focus, meaningful link text, headings in the correct order.

### 8.3 Tooling and CI
- `composer.json` for **dev tools only** (PHPCS/WPCS, PHPStan, PHPUnit, Brain Monkey). Never shipped.
- **GitHub Actions** on every push/PR: PHPCS, PHPStan, PHPUnit across the supported PHP versions, and the **WordPress Plugin Check** action.
- A `blueprint.json` for WordPress Playground that installs and activates the plugin and creates one or two demo lists, so the developer (or a WordPress.org reviewer) can try it in one click. Check that outbound HTTP requests to the APIs work inside Playground; document any flag needed.
- `.distignore` plus a GitHub Action (or script) that builds a clean **installable ZIP** on tagged releases (excluding tests, dev config, `.git`).

### 8.4 WordPress.org readiness
- GPLv2-or-later licence headers; `readme.txt` in the official format (description, installation, FAQ, screenshots, changelog, upgrade notice).
- An **"External services"** section in `readme.txt` naming Europe PMC (EMBL-EBI) and NCBI E-utilities: what is sent (query strings, contact email, optional API key), when (on save, preview and scheduled refresh), with links to their terms of use and privacy policies.
- No tracking or analytics, no admin nags, no calls to any service other than the selected data sources.
- The plugin name/slug must not begin with a third-party trademark (e.g. "PubMed", "Europe PMC"). Before release, check the slug is free on WordPress.org.
- Must pass Plugin Check with no errors.

---

## 9. Suggested repository layout

```
lab-reflist/
├── lab-reflist.php          # main plugin file (headers, bootstrap)
├── uninstall.php
├── readme.txt               # WordPress.org readme
├── README.md                # GitHub readme (development notes)
├── CLAUDE.md                # conventions for Claude Code
├── SPEC.md                  # this document
├── CHANGELOG.md
├── includes/                # namespaced PHP classes
├── templates/               # overridable output templates
├── assets/                  # admin.css, admin.js, frontend.css, block/
├── languages/
├── tests/  (unit/, fixtures/)
├── blueprint.json
├── composer.json  phpcs.xml.dist  phpstan.neon.dist  phpunit.xml.dist  .distignore
└── .github/workflows/       # ci.yml, release.yml
```

---

## 10. Acceptance criteria (v1)

1. An editor can create a list, use the query helper to draft an author query, test it, exclude two wrong papers from the preview, save, and paste the shortcode into a Beaver Builder module. The page shows a correctly formatted list.
2. Named views (e.g. `[lab_reflist list="team" view="home-page"]`) show the list with that view's settings, and an unknown list slug produces no output for visitors and a clear notice for logged-in list managers.
3. With the external API unreachable, pages still render the last good results, and the admin shows the error.
4. Front-end render of a 200-reference list from cache adds no external requests and only a few milliseconds.
5. Both sources produce equivalent-looking citations for the same papers.
6. Each reference has a DOI link (when a DOI exists) and a Europe PMC link; PubMed link when a PMID exists.
7. CI is green: PHPCS, PHPStan, PHPUnit and Plugin Check.
8. Deactivating and reactivating keeps data; uninstalling with "delete data" removes everything.

---

## 11. Things to decide and justify in Phase 0

- `lite` vs `core` result type for Europe PMC; `esummary` vs `efetch` for PubMed.
- Exactly how preprint→published linking is detected.
- Whether stored results live in post meta (preferred) or a custom table, given lists of up to ~1000 records.
- Whether the block can be built without a build step.
- Any part of this spec that is over-engineered for v1 and could be deferred.

---

## 12. Phases (stop and wait for approval after each)

**Phase 0 — Plan (no plugin code).** Initialise git. Read this spec, verify the API details in section 5 against official docs, and make the decisions in section 11. Propose the architecture/file layout and test strategy. List questions and any recommended changes to the spec. Create `CLAUDE.md`. Commit.

**Phase 1 — Skeleton and data layer.** Plugin bootstrap, autoloader, source interface and both sources, normaliser, fixtures and unit tests, dev tooling and GitHub Actions CI. A simple debug admin page may print raw normalised results for one hard-coded query. Show me how to run it in Playground.

**Phase 2 — Admin experience.** CPT, list table, edit screen with all fields, validation, REST preview with exclude actions and diff, query helper, help content, settings page, capabilities.

**Phase 3 — Caching, scheduling and front end.** Stored results, HTML cache, cron runner with locking/backoff, refresh-on-save, shortcode, templates, CSS, author highlighting, year grouping, `<details>` toggle.

**Phase 4 — Block, packaging, publish-readiness.** Dynamic block, i18n/.pot, uninstall, `readme.txt` with External services section, Playground blueprint, release ZIP workflow, Plugin Check clean, accessibility pass.

**Phase 5 — Real-world test support.** Help me install the ZIP on a staging site, recreate the `team` list, compare output against the current live page, and fix issues. Write a short user guide for list editors (can double as the Help page).
