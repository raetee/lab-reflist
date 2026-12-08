# CLAUDE.md — Lab Reflist

Standing conventions for Claude Code sessions on this repository. `SPEC.md` is the full specification; read it before starting a new phase. `docs/phase0-plan.md` records the Phase 0 decisions, verified API facts and agreed architecture. If this file and the spec disagree, ask.

## Phase status

| Phase | Scope | Status |
|---|---|---|
| 0 | Plan, API verification, decisions, CLAUDE.md | Approved 2026-12-07 |
| 1 | Skeleton, autoloader, sources, normaliser, fixtures, unit tests, CI | Approved 2026-12-07 |
| 2 | Admin: CPT, list table, edit screen, REST preview, query helper, help, settings, capabilities | Approved 2026-12-07 |
| 3 | Stored results, HTML cache, cron, shortcode, templates, CSS, views, shared views | Approved 2026-12-08 |
| 4 | Block, i18n, uninstall, readme.txt, blueprint, release ZIP, Plugin Check, a11y | Approved 2026-12-08 |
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
| Shortcode | `lab_reflist` (attributes `list="slug"`, optional `view="view-slug"`) |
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

Node.js LTS is installed (v26.14.0, at `C:\Program Files\nodejs`). Shells started before the install may lack it on PATH. In PowerShell, run `$env:Path = [Environment]::GetEnvironmentVariable("Path","Machine") + ";" + [Environment]::GetEnvironmentVariable("Path","User")` first. GitHub CLI is at `C:\Program Files\GitHub CLI\gh.exe` and signed in as `raetee`. The repo is `raetee/lab-reflist` (public).

- Run the plugin locally: `npx @wp-playground/cli@latest server --port=9400 --login --mount-dir . /wordpress/wp-content/plugins/lab-reflist`. Use `--mount-dir` rather than `--auto-mount`, which names the folder after the checkout. `.claude/launch.json` has this as the `playground` preview. Outbound HTTP to Europe PMC/NCBI works in Playground with no extra flags (verified 2026-12-07).
- The `playground` preview also passes `--blueprint blueprint.json`, which creates demo lists and the page `/reference-list-demo/`. Edit `tools/blueprint-demo.php`, then rebuild both blueprints with `node tools/build-blueprints.mjs`.
- **Never delete the plugin in the mounted Playground**: the plugin folder is the repo, and deleting the plugin deletes it.
- If the browser lands on wp-login in a fresh Playground, clear the stale cookie in the page (`document.cookie='playground_auto_login_already_happened=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/'`), request `/`, then reload.
- Testing uninstall: run a script in a throwaway WordPress with `npx @wp-playground/cli@latest php --php 8.1 --mount-dir <repo> /wordpress/wp-content/plugins/lab-reflist --mount-dir <scratch> /tools -- /tools/uninstall-test.php` (WordPress is installed for that run only).
- Version strings live in `lab-reflist.php` (header and `LABRL_VERSION`), `readme.txt` (Stable tag), `assets/block/block.json`, `assets/block/index.asset.php` and `CHANGELOG.md`.
- With `--login`, Playground signs in every visitor. To view a page logged out, send its cookie: `curl -b "playground_auto_login_already_happened=1" http://127.0.0.1:9400/page/`. WP-Cron never fires by itself in Playground CLI; test background refreshes on staging.
- Quick local syntax/class-load check without installing PHP: `npx @wp-playground/cli@latest php --php 8.1 --wordpress-install-mode do-not-attempt-installing --mount-dir <repo> /repo -- /repo/<script>.php`. Put `--` before the script path, because `--mount-dir` swallows the following arguments.
- Lint, static analysis, tests and Plugin Check: push, then `gh run watch <id> --repo raetee/lab-reflist`, and `gh run view --job <id> --log-failed`.
- Re-fetch fixtures: `powershell -ExecutionPolicy Bypass -File tests/fixtures/fetch-fixtures.ps1`.
- Release ZIP (Phase 4): push a tag `vX.Y.Z` (`.github/workflows/release.yml` builds it using `.distignore`).

## Lessons from CI

- WPCS/Plugin Check `ExceptionNotEscaped`: escape messages when creating exceptions (`esc_html()` doesn't double-encode, so escaping again on output is safe). `throw Helper::make(...)` is still flagged, so helpers that build exceptions must throw them themselves (return type `never`).
- Full `@param`/`@throws` doc comments are required. `{@inheritDoc}` alone fails PHPCS.
- No `count()` in loop conditions; no short ternary `?:`; align `=` in consecutive assignments and `=>` in arrays; associative arrays with more than one item go one item per line.

## Tests

- `tests/unit/`: PHPUnit and Brain Monkey. No WordPress install needed.
- `tests/fixtures/`: saved real API responses (Europe PMC JSON, PubMed esummary JSON). Name them after the query, e.g. `epmc-lite-auth-lochmuller-2020-2021.json`. Never edit a fixture by hand. To refresh one, re-fetch it and note the date in `tests/fixtures/README.md`.
- Every bug fix comes with a test that fails without the fix.
