# CLAUDE.md — Lab Reflist

Standing conventions for Claude Code sessions on this repository. `SPEC.md` is the full specification; read it before starting a new phase. `docs/phase0-plan.md` records the Phase 0 decisions, verified API facts and agreed architecture. If this file and the spec disagree, ask.

## Phase status

| Phase | Scope | Status |
|---|---|---|
| 0 | Plan, API verification, decisions, CLAUDE.md | **Done, awaiting approval** |
| 1 | Skeleton, autoloader, sources, normaliser, fixtures, unit tests, CI | Not started |
| 2 | Admin: CPT, list table, edit screen, REST preview, query helper, help, settings, capabilities | Not started |
| 3 | Stored results, HTML cache, cron, shortcode, templates, CSS | Not started |
| 4 | Block, i18n, uninstall, readme.txt, blueprint, release ZIP, Plugin Check, a11y | Not started |
| 5 | Staging install support, user guide | Not started |

Stop at the end of every phase. Summarise what was built and how to test it, then wait for approval. Update this table when a phase is approved.

## Working with the developer

- The developer is a biomedical scientist, not a PHP developer. Explain decisions in plain language. Before running a command they may not recognise, say in one line what it does and why.
- Make small git commits with clear messages.
- **Never touch a live website.** Test in WordPress Playground, then on a staging site the developer installs manually.
- **Verify, don't assume.** Check external API behaviour against official docs and/or a live request before relying on it.
- No secrets in the repository. The API key and contact email go in the WordPress settings screen.

## Local environment (as found in Phase 0, 2026-12-07)

- Windows 11, Git for Windows, PowerShell plus Git Bash.
- **Not installed:** PHP, Composer, Python, WSL. Node.js was not on PATH at Phase 0, but the Playground CLI needs it (see docs/phase0-plan.md).
- PHPCS, PHPStan, PHPUnit and Plugin Check run in **GitHub Actions**, not locally. Ask before proposing a local PHP install.
- On Windows Git Bash, `curl --data-urlencode` with non-ASCII text (e.g. `ü`) gives wrong results. Percent-encode UTF-8 by hand or use PowerShell.

## Naming and prefixes

| Thing | Value |
|---|---|
| Plugin slug / text domain / folder | `lab-reflist` |
| PHP namespace | `LabReflist\` (PSR-4 from `includes/`) |
| Global prefix (options, meta, hooks, transients, handles, cron) | `labrl_` (hook names: `labrl_…`; asset handles: `labrl-…`) |
| Custom post type | `labrl_list` |
| Capability | `manage_labrl_lists` |
| REST namespace | `lab-reflist/v1` |
| Shortcode | `lab_reflist` (attribute `list="slug"`) |
| Block name | `lab-reflist/list` |
| CSS classes | BEM, root `labrl-` (`labrl-list`, `labrl-ref__title`, …) |
| Theme template override folder | `{theme}/lab-reflist/` |

Every global identifier must carry one of these prefixes.

## Coding standards

- PHP **8.1+**. Use typed properties, return types, `declare(strict_types=1)` in files under `includes/` that contain only classes. Avoid PHP 8.2+ syntax (readonly classes, DNF types, etc.).
- **WordPress Coding Standards** (WPCS 3.x) via `phpcs.xml.dist`: tabs, Yoda conditions, snake_case functions, methods and variables. WPCS normally wants `class-foo-bar.php` file names. This project uses PSR-4 names instead (`includes/Sources/EuropePmcSource.php`, class `EuropePmcSource`) and excludes only the file-name sniff.
- **PHPStan** with `szepeviktor/phpstan-wordpress`, level 6 to start.
- WordPress core APIs only. No runtime Composer dependencies, no frameworks, no jQuery, no JS build step.
- Security: sanitise input on the way in, escape late on output, a nonce on every form/action, a capability check on every admin page, action and REST route. Don't access the database directly where core APIs work.
- No front-end JavaScript. Front-end CSS is enqueued only when a list renders.
- A failed refresh must **never** replace good stored results.
- A front-end page view must **never** make an external HTTP request.
- Accessibility: labels on every control, keyboard-operable UI, visible focus, meaningful link names, correct heading order.
- All user-facing strings are translatable with the `lab-reflist` text domain.

## Architecture in one paragraph

`Sources/` adapters (Europe PMC, PubMed) implement `SourceInterface` and return arrays of normalised `Record` objects. The `Refresh/` service runs fetch → merge always-include → filter (excludes, pub types, preprints, dedup) → sort → cap, then saves "last known good" results to post meta. `Render/` turns stored records into HTML through an overridable template. `Cache/` holds the rendered-HTML transient. `Cron/` refreshes due lists in the background. `Admin/`, `Rest/` and `Block/` are thin layers over these. See `docs/phase0-plan.md` for the file layout.

## Commands

Commands marked † need Node.js LTS installed.

- † Run the plugin locally: `npx @wp-playground/cli@latest server --auto-mount` (run from the repo root; prints a localhost URL).
- † Try the blueprint: `npx @wp-playground/cli@latest server --auto-mount --blueprint=blueprint.json`.
- Lint, static analysis, tests and Plugin Check: push to GitHub and read the Actions tab (`.github/workflows/ci.yml`).
- Release ZIP: push a tag `vX.Y.Z` (`.github/workflows/release.yml` builds it using `.distignore`).

## Tests

- `tests/unit/`: PHPUnit and Brain Monkey. No WordPress install needed.
- `tests/fixtures/`: saved real API responses (Europe PMC JSON, PubMed esummary JSON). Name them after the query, e.g. `epmc-lite-auth-lochmuller-2020-2021.json`. Never edit a fixture by hand. To refresh one, re-fetch it and note the date in `tests/fixtures/README.md`.
- Every bug fix comes with a test that fails without the fix.
