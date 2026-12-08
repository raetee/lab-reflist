# Lab Reflist

A WordPress plugin that shows lists of scientific references, each generated from a saved Europe PMC or PubMed search. See [readme.txt](readme.txt) for what it does, [SPEC.md](SPEC.md) for the specification and [docs/phase0-plan.md](docs/phase0-plan.md) for the design decisions.

Status: **Phase 4 approved**; Phase 5 (staging install and user guide) next. Not yet tested on a real site.

## Try it

- **Online, one click:** [open it in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/raetee/lab-reflist/main/.wordpress-org/blueprints/blueprint.json). This installs the plugin from the `main` branch and creates two demo lists and a demo page.
- **On your computer:** see below.

## Run it locally (WordPress Playground)

You need [Node.js LTS](https://nodejs.org/). PHP is not needed: Playground runs WordPress inside Node.

From the repository folder:

```powershell
npx @wp-playground/cli@latest server --port=9400 --login --mount-dir . /wordpress/wp-content/plugins/lab-reflist --blueprint blueprint.json
```

Then open http://127.0.0.1:9400/reference-list-demo/. The blueprint activates the plugin and creates two demo lists, a shared "Sidebar" view and a demo page (it fetches real results, so the first start takes about a minute).

The site lives in memory and is reset each time you stop the command (Ctrl+C). Code changes are picked up on the next page load.

**Do not delete the plugin from the Plugins screen of this local site.** The plugin folder is your working copy, mounted into Playground, and deleting the plugin deletes the folder. Uninstall is tested in a separate, throwaway WordPress (see "Testing uninstall" in [CLAUDE.md](CLAUDE.md)).

### Demo content

The demo lists and page come from [tools/blueprint-demo.php](tools/blueprint-demo.php). After editing it, rebuild both blueprints:

```powershell
node tools/build-blueprints.mjs
```

This writes `blueprint.json` (local: activates the mounted plugin) and `.wordpress-org/blueprints/blueprint.json` (online: installs the plugin from GitHub).

## Staging test and user guide

- [docs/staging-test.md](docs/staging-test.md): installing the ZIP on the staging site and checking it against the acceptance criteria, including a comparison with the current live publications list.
- The user guide for list editors is built into the plugin: **Reference Lists → Help** ("Using reference lists", then "Writing queries").

## Checks

PHPCS (WordPress Coding Standards), PHPStan, PHPUnit (PHP 8.1–8.5), the translation template and WordPress Plugin Check run on GitHub Actions for every push. Results are on the [Actions tab](https://github.com/raetee/lab-reflist/actions). The translation template (`lab-reflist.pot`) can be downloaded from each run's artifacts and is included in release ZIPs.

To run the PHP checks on your own machine instead, you would need PHP 8.1+ and Composer: `composer install`, then `composer lint`, `composer analyse`, `composer test`.

## Releases

1. Update the version in `lab-reflist.php` (header and `LABRL_VERSION`), `readme.txt` (`Stable tag`, changelog, upgrade notice), `assets/block/block.json`, `assets/block/index.asset.php` and [CHANGELOG.md](CHANGELOG.md). Check `Tested up to` against the current WordPress version.
2. Commit, then push a tag: `git tag v0.2.0` and `git push origin v0.2.0`.
3. The [release workflow](.github/workflows/release.yml) builds `lab-reflist-0.2.0.zip` (without tests and development files, see `.distignore`, and with the `.pot` file) and attaches it to a GitHub release. That ZIP installs through Plugins → Add New → Upload Plugin.

## Test fixtures

`tests/fixtures/` holds real API responses. See [tests/fixtures/README.md](tests/fixtures/README.md) for how to refresh them.

## Licence

GPL-2.0-or-later. Copyright (C) 2026 raetee.
