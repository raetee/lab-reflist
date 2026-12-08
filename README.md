# Lab Reflist

A WordPress plugin that shows lists of scientific references, each generated from a saved Europe PMC or PubMed search. See [SPEC.md](SPEC.md) for the specification and [docs/phase0-plan.md](docs/phase0-plan.md) for the design decisions.

Status: **Phase 1** (data layer, tests and CI). Not ready for production sites.

## Run it locally (WordPress Playground)

You need [Node.js LTS](https://nodejs.org/). PHP is not needed: Playground runs WordPress inside Node.

From the repository folder:

```powershell
npx @wp-playground/cli@latest server --port=9400 --login --mount-dir . /wordpress/wp-content/plugins/lab-reflist
```

Then open http://127.0.0.1:9400/wp-admin/plugins.php, activate **Lab Reflist**, and open **Reference Lists** in the admin menu.

The site lives in memory and is reset each time you stop the command (Ctrl+C). Code changes are picked up on the next page load.

## Checks

PHPCS (WordPress Coding Standards), PHPStan, PHPUnit (PHP 8.1–8.5) and WordPress Plugin Check run on GitHub Actions for every push. Results are on the [Actions tab](https://github.com/raetee/lab-reflist/actions).

To run them on your own machine instead, you would need PHP 8.1+ and Composer: `composer install`, then `composer lint`, `composer analyse`, `composer test`.

## Test fixtures

`tests/fixtures/` holds real API responses. See [tests/fixtures/README.md](tests/fixtures/README.md) for how to refresh them.

## Licence

GPL-2.0-or-later. Copyright (C) 2026 raetee.
