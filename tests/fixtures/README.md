# Test fixtures

Real responses saved from the live APIs. **Never edit these by hand.**

To re-download them, run this from the repository root:

```powershell
powershell -ExecutionPolicy Bypass -File tests/fixtures/fetch-fixtures.ps1
```

Then review the diff. Live data changes over time (new papers, citation counts), so tests that check specific records may need updating.

| Fetched | By |
|---|---|
| 2026-12-07 | Phase 1 set-up |

## What each file is for

### `europepmc/` (POST `searchPOST`)

| File | Query and purpose |
|---|---|
| `lite-auth-lochmuller-h-2026.json` | `AUTH:"Lochmuller H" AND PUB_YEAR:[2026 TO 2026]`, 25 of 38. A normal page; titles with `&lt;i&gt;` entities. |
| `lite-reference-pmids.json` | The 11 PMIDs on the developer's reference page. Used for the comparison with PubMed. Includes diacritics and an erratum. |
| `lite-mixed-ids.json` | One DOI, PMID, PMCID and PPR id lookup: a 50-author paper, an article number and a Research Square preprint. |
| `lite-preprints-md-2021.json` | 10 preprints with server names (medRxiv, bioRxiv, Research Square, Authorea). |
| `core-preprints-with-published-version.json` | `resultType=core`, 3 preprints whose `commentCorrectionList` has "Preprint of" links. |
| `lite-paging-page1.json`, `lite-paging-page2.json` | `pageSize=3` cursor paging. |
| `lite-no-results.json` | Zero hits. |
| `error-page-size.json` | API error body (`pageSize=1001`). |

### `pubmed/` (POST E-utilities)

| File | Purpose |
|---|---|
| `esearch-lochmuller-h.json` | `term=lochmuller h`, `retmax=11`, `sort=pub_date`. |
| `esummary-reference-pmids.json` | Summaries of the 11 reference-page PMIDs. |
| `esummary-mixed.json` | A 50-author paper, an article-number paper, a medRxiv preprint with "Update in", a bioRxiv preprint and an erratum. |
| `esearch-no-results.json` | `zzyzxqwv q[au]`. PubMed drops the unknown word and searches `q[Author]` instead (`errorlist.phrasesnotfound`). |
| `esearch-error-retstart.json` | `ERROR` response (`retstart` over the 9,999 limit). |
| `esummary-invalid-id.json` | One valid PMID and one invalid PMID (the invalid one returns an `error` entry). |
