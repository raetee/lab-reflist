<#
.SYNOPSIS
  Re-downloads the real API responses used as unit-test fixtures.

.DESCRIPTION
  Run from the repository root:  powershell -ExecutionPolicy Bypass -File tests/fixtures/fetch-fixtures.ps1
  Files are written as UTF-8 exactly as the APIs return them. Never edit them by hand.
  After running, review the diff: tests that assert on specific records may need updating,
  because live data changes over time. Record the date in tests/fixtures/README.md.
#>
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
$ua = 'lab-reflist-test-fixtures/1.0 (+https://github.com/raetee/lab-reflist)'
$epmc = 'https://www.ebi.ac.uk/europepmc/webservices/rest/searchPOST'
$eutils = 'https://eutils.ncbi.nlm.nih.gov/entrez/eutils'

function Save-Response([string] $path, [string] $uri, [hashtable] $form, [string] $method = 'POST') {
	$out = Join-Path $root $path
	New-Item -ItemType Directory -Force (Split-Path $out) | Out-Null
	try {
		if ($method -eq 'POST') {
			Invoke-WebRequest -Uri $uri -Method Post -Body $form -UserAgent $ua -OutFile $out -TimeoutSec 90 -UseBasicParsing
		} else {
			Invoke-WebRequest -Uri $uri -UserAgent $ua -OutFile $out -TimeoutSec 90 -UseBasicParsing
		}
	} catch [System.Net.WebException] {
		# Keep error bodies too: some fixtures are deliberately error responses.
		$resp = $_.Exception.Response
		if ($null -eq $resp) { throw }
		$reader = New-Object System.IO.StreamReader($resp.GetResponseStream())
		[System.IO.File]::WriteAllText($out, $reader.ReadToEnd(), (New-Object System.Text.UTF8Encoding($false)))
	}
	Write-Host ("{0,-55} {1,8:N0} bytes" -f $path, (Get-Item $out).Length)
}

function Epmc([string] $path, [string] $query, [string] $resultType = 'lite', [int] $pageSize = 25, [string] $cursor = '*') {
	Save-Response "europepmc/$path" $epmc @{
		query = $query; format = 'json'; resultType = $resultType; pageSize = $pageSize
		cursorMark = $cursor; sort = 'P_PDATE_D desc'; synonym = 'false'
	}
}

function Eutils([string] $path, [string] $tool, [hashtable] $form) {
	$form.tool = 'lab-reflist-test-fixtures'
	Save-Response "pubmed/$path" "$eutils/$tool" $form
	Start-Sleep -Milliseconds 400 # stay under 3 requests per second
}

# The 11 most recent PMIDs on the developer's reference page (PubMed query "lochmuller h"), 2026-12-07.
$referencePmids = '43133586,43131495,43127902,43114627,42972444,42935765,42925768,42905887,42904565,42758088,42509760'

# ---------- Europe PMC ----------
Epmc 'lite-auth-lochmuller-h-2026.json' 'AUTH:"Lochmuller H" AND PUB_YEAR:[2026 TO 2026]'
Epmc 'lite-reference-pmids.json' ((($referencePmids -split ',') | ForEach-Object { "EXT_ID:$_" }) -join ' OR ' | ForEach-Object { "($_) AND SRC:MED" })
Epmc 'lite-mixed-ids.json' 'DOI:"10.1056/nejmoa2002276" OR (EXT_ID:34930981 AND SRC:MED) OR PMCID:PMC7492078 OR (EXT_ID:PPR362717 AND SRC:PPR)'
Epmc 'lite-preprints-md-2021.json' 'SRC:PPR AND PUB_YEAR:2021 AND TITLE:"muscular dystrophy"' 'lite' 10
Epmc 'core-preprints-with-published-version.json' 'SRC:PPR AND PUB_YEAR:2021 AND TITLE:"muscular dystrophy" AND HAS_PUBLISHED_VERSION:Y' 'core' 3
Epmc 'lite-paging-page1.json' 'AUTH:"Lochmuller H" AND PUB_YEAR:[2025 TO 2025]' 'lite' 3
$next = (Get-Content (Join-Path $root 'europepmc/lite-paging-page1.json') -Raw -Encoding UTF8 | ConvertFrom-Json).nextCursorMark
Epmc 'lite-paging-page2.json' 'AUTH:"Lochmuller H" AND PUB_YEAR:[2025 TO 2025]' 'lite' 3 $next
Epmc 'lite-no-results.json' 'AUTH:"Zzyzxqwv Q"'
Epmc 'error-page-size.json' 'AUTH:"Lochmuller H"' 'lite' 1001

# ---------- PubMed E-utilities ----------
Eutils 'esearch-lochmuller-h.json' 'esearch.fcgi' @{ db = 'pubmed'; term = 'lochmuller h'; retmode = 'json'; retmax = '11'; sort = 'pub_date' }
Eutils 'esummary-reference-pmids.json' 'esummary.fcgi' @{ db = 'pubmed'; id = $referencePmids; retmode = 'json'; version = '2.0' }
# 50-author NEJM paper, Sci Rep article-number paper, medRxiv preprint with "Update in", bioRxiv preprint, an erratum.
Eutils 'esummary-mixed.json' 'esummary.fcgi' @{ db = 'pubmed'; id = '33176083,34930981,38746462,43134323,43133586'; retmode = 'json'; version = '2.0' }
Eutils 'esearch-no-results.json' 'esearch.fcgi' @{ db = 'pubmed'; term = 'zzyzxqwv q[au]'; retmode = 'json'; retmax = '5' }
Eutils 'esearch-error-retstart.json' 'esearch.fcgi' @{ db = 'pubmed'; term = 'muscular dystrophy'; retmode = 'json'; retmax = '5'; retstart = '20000' }
Eutils 'esummary-invalid-id.json' 'esummary.fcgi' @{ db = 'pubmed'; id = '1,99999999999'; retmode = 'json'; version = '2.0' }

Write-Host 'Done. Review the diff and update tests/fixtures/README.md with today''s date.'
