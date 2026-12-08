<?php
/**
 * Acceptance criterion 5: both sources produce equivalent citations for the same papers.
 * Uses the 11 papers from the developer's reference page, fetched from both APIs on 2026-12-07.
 */

declare(strict_types=1);

namespace LabReflist\Tests\Sources;

use LabReflist\Model\Record;
use LabReflist\Sources\EuropePmcNormaliser;
use LabReflist\Sources\PubMedNormaliser;
use LabReflist\Support\Text;
use LabReflist\Tests\TestCase;

final class SourceEquivalenceTest extends TestCase {

	/**
	 * @return array{0: array<string, Record>, 1: array<string, Record>} Europe PMC and PubMed records keyed by PMID.
	 */
	private function both(): array {
		$epmc = array();
		foreach ( self::json_fixture( 'europepmc/lite-reference-pmids.json' )['resultList']['result'] as $raw ) {
			$r                = EuropePmcNormaliser::normalise( $raw );
			$epmc[ $r->pmid ] = $r;
		}
		$pubmed = array();
		$result = self::json_fixture( 'pubmed/esummary-reference-pmids.json' )['result'];
		foreach ( $result['uids'] as $uid ) {
			$r                  = PubMedNormaliser::normalise( $result[ $uid ] );
			$pubmed[ $r->pmid ] = $r;
		}
		return array( $epmc, $pubmed );
	}

	public function test_same_papers_found(): void {
		[ $epmc, $pubmed ] = $this->both();
		$this->assertCount( 11, $epmc );
		$this->assertEqualsCanonicalizing( array_keys( $pubmed ), array_keys( $epmc ) );
	}

	public function test_citation_fields_match(): void {
		[ $epmc, $pubmed ] = $this->both();
		foreach ( $pubmed as $pmid => $p ) {
			$e = $epmc[ $pmid ];
			$this->assertSame( $p->uid, $e->uid, "uid $pmid" );
			$this->assertSame( $p->doi_key(), $e->doi_key(), "DOI $pmid" );
			$this->assertSame( $p->journal_abbrev, $e->journal_abbrev, "journal $pmid" );
			$this->assertSame( $p->year, $e->year, "year $pmid" );
			$this->assertSame( $p->volume, $e->volume, "volume $pmid" );
			$this->assertSame( $p->issue, $e->issue, "issue $pmid" );
			// Europe PMC can lag behind PubMed for new PMCIDs; they must never conflict.
			if ( '' !== $p->pmcid && '' !== $e->pmcid ) {
				$this->assertSame( $p->pmcid, $e->pmcid, "PMCID $pmid" );
			}
			$this->assertSame( Text::fold( $p->title ), Text::fold( $e->title ), "title $pmid" );
			$this->assertSame( count( $p->authors ), count( $e->authors ), "author count $pmid" );
			// PubMed esummary drops diacritics in some names (e.g. "Eisenkolbl A" vs "Eisenkölbl A").
			$this->assertSame( array_map( array( Text::class, 'fold' ), $p->authors ), array_map( array( Text::class, 'fold' ), $e->authors ), "authors $pmid" );
		}
	}

	public function test_known_difference_pmcid_lag(): void {
		[ $epmc, $pubmed ] = $this->both();
		$this->assertSame( 'PMC13833735', $pubmed['43127902']->pmcid );
		$this->assertSame( '', $epmc['43127902']->pmcid );
	}

	public function test_known_difference_article_numbers(): void {
		// Europe PMC fills pageInfo with the article number for some online journals; PubMed leaves pages empty.
		[ $epmc, $pubmed ] = $this->both();
		$this->assertSame( '', $pubmed['42509760']->pages );
		$this->assertSame( '966', $epmc['42509760']->pages );
	}
}
