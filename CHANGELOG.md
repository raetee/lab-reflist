# Changelog

All notable changes to Lab Reflist. The user-facing summary is also in the `== Changelog ==` section of [readme.txt](readme.txt).

## 0.1.0 (2026-12-08)

First version.

- Reference lists stored as a private post type, managed under **Reference Lists** by Administrators and Editors.
- Europe PMC and PubMed sources, with year range, preprint handling, publication-type filter, sort and maximum results.
- "Build an author query" helper, "Test query" preview with one-click exclude, and a Help page with examples for both databases.
- Always include / always exclude by PMID, PMCID, DOI or preprint id.
- Background refresh with WP-Cron, refresh after saving and "Refresh now"; a failed refresh never replaces good results, and retries back off from 15 minutes to 7 days.
- Front end from stored results and cached HTML only (no external requests on page views); NLM/Vancouver citations; author highlighting; year headings at a chosen heading level; "Show all" toggle without JavaScript; overridable template.
- Views per list and shared views (Settings), picked by the shortcode `[lab_reflist list="…" view="…"]` or the **Reference list** block.
- Settings: contact email, NCBI API key, timeouts, limits, display defaults, shared views, "Clear all caches", diagnostics.
- Uninstall removes all data only when "Delete all lists and settings" is ticked.
