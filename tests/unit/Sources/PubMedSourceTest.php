<?php
declare(strict_types=1);

namespace LabReflist\Tests\Sources;

use LabReflist\Model\Identifier;
use LabReflist\Model\SearchOptions;
use LabReflist\Sources\PubMedSource;
use LabReflist\Sources\SourceError;
use LabReflist\Tests\FakeClient;
use LabReflist\Tests\TestCase;

final class PubMedSourceTest extends TestCase {

	/** @var array<int, float> */
	private array $sleeps = array();

	private function source( FakeClient $client, string $api_key = '' ): PubMedSource {
		return new PubMedSource(
			$client,
			'lab@example.org',
			$api_key,
			function ( float $s ): void {
				$this->sleeps[] = $s;
			}
		);
	}

	public function test_build_query_clauses(): void {
		$s = $this->source( new FakeClient( array() ) );
		$this->assertSame( '(lochmuller h)', $s->build_query( 'lochmuller h', new SearchOptions() ) );
		$this->assertSame(
			'(Smith J[au]) AND 2020:2024[dp] NOT preprint[pt]',
			$s->build_query( 'Smith J[au]', new SearchOptions( year_from: 2020, year_to: 2024, include_preprints: false ) )
		);
	}

	public function test_search_runs_esearch_then_esummary_in_order(): void {
		$client = new FakeClient(
			array(
				self::fixture( 'pubmed/esearch-lochmuller-h.json' ),
				self::fixture( 'pubmed/esummary-reference-pmids.json' ),
			)
		);
		// The esummary fixture holds a different (overlapping) set of PMIDs; missing ones become warnings.
		$result = $this->source( $client )->search( 'lochmuller h', new SearchOptions( max_results: 11 ) );

		$this->assertSame( PubMedSource::ESEARCH_URL, $client->requests[0]['url'] );
		$f = $client->requests[0]['fields'];
		$this->assertSame( 'pubmed', $f['db'] );
		$this->assertSame( '(lochmuller h)', $f['term'] );
		$this->assertSame( 11, $f['retmax'] );
		$this->assertSame( 'pub_date', $f['sort'] );
		$this->assertSame( 'json', $f['retmode'] );
		$this->assertSame( 'lab-reflist', $f['tool'] );
		$this->assertSame( 'lab@example.org', $f['email'] );
		$this->assertArrayNotHasKey( 'api_key', $f );

		$this->assertSame( PubMedSource::ESUMMARY_URL, $client->requests[1]['url'] );
		$this->assertSame( '2.0', $client->requests[1]['fields']['version'] );
		$this->assertSame( 750, $result->total_hits );

		// Records come back in esearch order.
		$this->assertSame(
			array( '43131495', '43133586', '43127902', '42925768', '42904565', '42905887', '42935765', '42758088', '43114627' ),
			array_map( static fn( $r ) => $r->pmid, $result->records )
		);
		$this->assertSame(
			array( 'PubMed returned no summary for PMID 42501775.', 'PubMed returned no summary for PMID 42261210.' ),
			$result->warnings
		);
	}

	public function test_throttles_between_requests(): void {
		$client = new FakeClient(
			array(
				self::fixture( 'pubmed/esearch-lochmuller-h.json' ),
				self::fixture( 'pubmed/esummary-reference-pmids.json' ),
			)
		);
		$this->source( $client )->search( 'q', new SearchOptions() );
		$this->assertCount( 1, $this->sleeps, 'One wait before the second request' );
		$this->assertGreaterThan( 0.3, $this->sleeps[0] );
		$this->assertLessThanOrEqual( 0.34, $this->sleeps[0] );
	}

	public function test_api_key_is_sent_and_shortens_throttle(): void {
		$client = new FakeClient(
			array(
				self::fixture( 'pubmed/esearch-lochmuller-h.json' ),
				self::fixture( 'pubmed/esummary-reference-pmids.json' ),
			)
		);
		$this->source( $client, 'KEY123' )->search( 'q', new SearchOptions() );
		$this->assertSame( 'KEY123', $client->requests[0]['fields']['api_key'] );
		$this->assertLessThanOrEqual( 0.11, $this->sleeps[0] );
	}

	public function test_phrases_not_found_produce_warning(): void {
		$client = new FakeClient(
			array(
				self::fixture( 'pubmed/esearch-no-results.json' ),
				self::fixture( 'pubmed/esummary-mixed.json' ),
			)
		);
		$result = $this->source( $client )->search( 'zzyzxqwv q[au]', new SearchOptions() );
		$this->assertStringContainsString( 'PubMed could not find these terms and ignored them', $result->warnings[0] );
		$this->assertStringContainsString( 'zzyzxqwv', $result->warnings[0] );
		$this->assertTrue( $result->unreliable, 'Ignored terms mark the result as unreliable' );
	}

	public function test_complete_search_is_reliable(): void {
		$client = new FakeClient(
			array(
				self::fixture( 'pubmed/esearch-lochmuller-h.json' ),
				self::fixture( 'pubmed/esummary-reference-pmids.json' ),
			)
		);
		$this->assertFalse( $this->source( $client )->search( 'lochmuller h', new SearchOptions( max_results: 11 ) )->unreliable );
	}

	public function test_terms_not_found_reads_both_lists(): void {
		$result = array(
			'errorlist'   => array( 'phrasesnotfound' => array( 'zzyzx', ' ' ) ),
			'warninglist' => array(
				'quotedphrasesnotfound' => array( '"no such phrase"', 'zzyzx' ),
				'phrasesnotfound'       => 'not a list',
			),
		);
		$this->assertSame( array( 'zzyzx', '"no such phrase"' ), PubMedSource::terms_not_found( $result ) );
		$this->assertSame( array(), PubMedSource::terms_not_found( array() ) );
	}

	public function test_esearch_error_becomes_source_error(): void {
		$client = new FakeClient( array( self::fixture( 'pubmed/esearch-error-retstart.json' ) ) );
		$this->expectException( SourceError::class );
		$this->expectExceptionMessage( 'cannot be larger than 9998' );
		$this->source( $client )->search( 'q', new SearchOptions() );
	}

	public function test_malformed_responses_fail(): void {
		$cases = array(
			array( 'oops' ),
			array( '{"header":{}}' ),
			array( '{"esearchresult":{"count":"1"}}' ),
			array( '{"esearchresult":{"count":"1","idlist":["1"]}}', '{"result":{}}' ),
		);
		foreach ( $cases as $bodies ) {
			try {
				$this->source( new FakeClient( $bodies ) )->search( 'q', new SearchOptions() );
				$this->fail( 'Expected SourceError for: ' . implode( ' | ', $bodies ) );
			} catch ( SourceError $e ) {
				$this->addToAssertionCount( 1 );
			}
		}
	}

	public function test_hides_preprints_with_published_version_by_default(): void {
		$esearch = '{"esearchresult":{"count":"5","idlist":["33176083","34930981","38746462","43134323","43133586"]}}';
		$client  = new FakeClient( array( $esearch, self::fixture( 'pubmed/esummary-mixed.json' ) ) );
		$result  = $this->source( $client )->search( 'q', new SearchOptions() );
		$pmids   = array_map( static fn( $r ) => $r->pmid, $result->records );
		$this->assertNotContains( '38746462', $pmids, 'medRxiv preprint with "Update in" hidden' );
		$this->assertContains( '43134323', $pmids, 'Unpublished preprint kept' );
		$this->assertSame( 5, $result->total_hits );
	}

	public function test_keeps_published_preprints_when_asked_and_sorts_oldest_first(): void {
		$esearch = '{"esearchresult":{"count":"5","idlist":["43134323","38746462","34930981"]}}';
		$client  = new FakeClient( array( $esearch, self::fixture( 'pubmed/esummary-mixed.json' ) ) );
		$result  = $this->source( $client )->search( 'q', new SearchOptions( hide_published_preprints: false, sort: SearchOptions::SORT_OLDEST ) );
		$this->assertSame( array( '34930981', '38746462', '43134323' ), array_map( static fn( $r ) => $r->pmid, $result->records ) );
	}

	public function test_fetch_by_ids_mixes_pmids_and_searchable_ids(): void {
		$client = new FakeClient(
			array(
				'{"esearchresult":{"count":"1","idlist":["33176083"]}}',
				self::fixture( 'pubmed/esummary-mixed.json' ),
			)
		);
		$ids    = Identifier::parse_list( "34930981\n10.1056/NEJMoa2002276\nPMC7492078\nPPR362717" )['ids'];
		$result = $this->source( $client )->fetch_by_ids( $ids );

		$this->assertSame( '"10.1056/nejmoa2002276"[doi] OR PMC7492078[pmcid]', $client->requests[0]['fields']['term'] );
		$this->assertSame( '34930981,33176083', $client->requests[1]['fields']['id'] );
		$this->assertCount( 2, $result->records );
		$this->assertSame( array( 'PPR362717 is a Europe PMC preprint id and cannot be looked up in PubMed.' ), $result->warnings );
	}

	public function test_fetch_by_pmids_only_skips_esearch(): void {
		$client = new FakeClient( array( self::fixture( 'pubmed/esummary-mixed.json' ) ) );
		$this->source( $client )->fetch_by_ids( Identifier::parse_list( '33176083' )['ids'] );
		$this->assertCount( 1, $client->requests );
		$this->assertSame( PubMedSource::ESUMMARY_URL, $client->requests[0]['url'] );
	}

	public function test_oldest_first_asks_for_the_last_ids(): void {
		$client = new FakeClient(
			array(
				self::fixture( 'pubmed/esearch-lochmuller-h.json' ),
				self::fixture( 'pubmed/esearch-lochmuller-h.json' ),
				self::fixture( 'pubmed/esummary-reference-pmids.json' ),
			)
		);
		$this->source( $client )->search( 'lochmuller h', new SearchOptions( max_results: 11, sort: SearchOptions::SORT_OLDEST ) );
		$this->assertCount( 3, $client->requests );
		$this->assertArrayNotHasKey( 'retstart', $client->requests[0]['fields'] );
		$this->assertSame( 750 - 11, $client->requests[1]['fields']['retstart'], 'Fixture reports 750 hits' );
		$this->assertSame( 11, $client->requests[1]['fields']['retmax'] );
	}

	public function test_date_added_uses_pubmed_default_order(): void {
		$client = new FakeClient(
			array(
				self::fixture( 'pubmed/esearch-lochmuller-h.json' ),
				self::fixture( 'pubmed/esummary-reference-pmids.json' ),
			)
		);
		$this->source( $client )->search( 'lochmuller h', new SearchOptions( max_results: 11, sort: SearchOptions::SORT_ADDED ) );
		$this->assertArrayNotHasKey( 'sort', $client->requests[0]['fields'] );
	}

	public function test_web_search_url(): void {
		$this->assertSame(
			'https://pubmed.ncbi.nlm.nih.gov/?term=%28lochmuller%20h%29%20AND%202020%3A2024%5Bdp%5D',
			$this->source( new FakeClient( array() ) )->build_web_search_url( '(lochmuller h) AND 2020:2024[dp]' )
		);
	}
}
