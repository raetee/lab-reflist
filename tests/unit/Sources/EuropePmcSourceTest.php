<?php
declare(strict_types=1);

namespace LabReflist\Tests\Sources;

use LabReflist\Http\HttpError;
use LabReflist\Model\Identifier;
use LabReflist\Model\SearchOptions;
use LabReflist\Sources\EuropePmcSource;
use LabReflist\Sources\SourceError;
use LabReflist\Tests\FakeClient;
use LabReflist\Tests\TestCase;

final class EuropePmcSourceTest extends TestCase {

	public function test_build_query_clauses(): void {
		$s = new EuropePmcSource( new FakeClient( array() ) );
		$this->assertSame(
			'(AUTH:"Smith J") AND NOT (SRC:PPR AND HAS_PUBLISHED_VERSION:Y)',
			$s->build_query( ' AUTH:"Smith J" ', new SearchOptions() )
		);
		$this->assertSame(
			'(AUTH:"Smith J") AND PUB_YEAR:[2020 TO 2024] AND NOT SRC:PPR',
			$s->build_query( 'AUTH:"Smith J"', new SearchOptions( year_from: 2020, year_to: 2024, include_preprints: false ) )
		);
		$this->assertSame(
			'(A OR B)',
			$s->build_query( 'A OR B', new SearchOptions( hide_published_preprints: false ) ),
			'Parentheses keep the user query intact when clauses are added'
		);
	}

	public function test_search_sends_expected_fields_and_normalises(): void {
		$client = new FakeClient( array( self::fixture( 'europepmc/lite-auth-lochmuller-h-2026.json' ) ) );
		$result = ( new EuropePmcSource( $client ) )->search( 'AUTH:"Lochmuller H"', new SearchOptions( year_from: 2026, year_to: 2026, max_results: 25 ) );

		$this->assertCount( 1, $client->requests );
		$req = $client->requests[0];
		$this->assertSame( EuropePmcSource::SEARCH_URL, $req['url'] );
		$this->assertSame( 'lite', $req['fields']['resultType'] );
		$this->assertSame( 'json', $req['fields']['format'] );
		$this->assertSame( 25, $req['fields']['pageSize'] );
		$this->assertSame( '*', $req['fields']['cursorMark'] );
		$this->assertSame( 'P_PDATE_D desc', $req['fields']['sort'] );
		$this->assertSame( 'false', $req['fields']['synonym'] );
		$this->assertStringContainsString( 'PUB_YEAR:[2026 TO 2026]', (string) $req['fields']['query'] );

		$this->assertSame( 38, $result->total_hits );
		$this->assertCount( 25, $result->records );
		$this->assertSame( $req['fields']['query'], $result->query_sent );
	}

	public function test_cursor_paging_until_max(): void {
		$client = new FakeClient(
			array(
				self::fixture( 'europepmc/lite-paging-page1.json' ),
				self::fixture( 'europepmc/lite-paging-page2.json' ),
			)
		);
		$result = ( new EuropePmcSource( $client ) )->search( 'q', new SearchOptions( max_results: 6, sort: SearchOptions::SORT_OLDEST ) );

		$this->assertCount( 2, $client->requests );
		$this->assertSame( 'P_PDATE_D asc', $client->requests[0]['fields']['sort'] );
		$this->assertSame( 6, $client->requests[0]['fields']['pageSize'] );
		$this->assertSame( 'AoJwgLPEzpkDKDUzNzM3NzI0', $client->requests[1]['fields']['cursorMark'] );
		$this->assertSame( 3, $client->requests[1]['fields']['pageSize'], 'Second page asks only for what is still needed' );
		$this->assertSame(
			array( 'MED:41464539', 'MED:41405177', 'MED:40879313', 'MED:40897395', 'MED:40834345', 'MED:40356341' ),
			array_map( static fn( $r ) => $r->uid, $result->records )
		);
		$this->assertSame( 28, $result->total_hits );
	}

	public function test_paging_stops_on_last_page(): void {
		// A page with no nextCursorMark is the last one, even if max_results is not reached.
		$client = new FakeClient( array( self::fixture( 'europepmc/lite-mixed-ids.json' ) ) );
		$result = ( new EuropePmcSource( $client ) )->search( 'q', new SearchOptions( max_results: 500 ) );
		$this->assertCount( 1, $client->requests );
		$this->assertCount( 3, $result->records );
	}

	public function test_no_results(): void {
		$client = new FakeClient( array( self::fixture( 'europepmc/lite-no-results.json' ) ) );
		$result = ( new EuropePmcSource( $client ) )->search( 'q', new SearchOptions() );
		$this->assertSame( array(), $result->records );
		$this->assertSame( 0, $result->total_hits );
	}

	public function test_api_error_message_becomes_source_error(): void {
		$client = new FakeClient( array( self::fixture( 'europepmc/error-page-size.json' ) ) );
		$this->expectException( SourceError::class );
		$this->expectExceptionMessage( 'Invalid page size provided' );
		( new EuropePmcSource( $client ) )->search( 'q', new SearchOptions() );
	}

	public function test_malformed_and_incomplete_responses_fail(): void {
		foreach ( array( 'not json', '{"version":"6.9"}', '{"hitCount":3,"resultList":{}}', '[]' ) as $body ) {
			try {
				( new EuropePmcSource( new FakeClient( array( $body ) ) ) )->search( 'q', new SearchOptions() );
				$this->fail( 'Expected SourceError for: ' . $body );
			} catch ( SourceError $e ) {
				$this->addToAssertionCount( 1 );
			}
		}
	}

	public function test_http_errors_propagate(): void {
		$client = new FakeClient( array( new HttpError( 'down', 503 ) ) );
		$this->expectException( HttpError::class );
		( new EuropePmcSource( $client ) )->search( 'q', new SearchOptions() );
	}

	public function test_published_links_fetched_only_when_preprints_shown_unhidden(): void {
		$client = new FakeClient(
			array(
				self::fixture( 'europepmc/lite-preprints-md-2021.json' ),
				self::fixture( 'europepmc/core-preprints-with-published-version.json' ),
				// The core fixture has a next cursor; an empty page ends the paging.
				self::fixture( 'europepmc/lite-no-results.json' ),
			)
		);
		$result = ( new EuropePmcSource( $client ) )->search( 'q', new SearchOptions( hide_published_preprints: false, max_results: 10 ) );

		$this->assertCount( 3, $client->requests );
		$this->assertSame( 'AoJgKDQ0NTU1OTE4', $client->requests[2]['fields']['cursorMark'] );
		$this->assertSame( 'core', $client->requests[1]['fields']['resultType'] );
		$this->assertStringEndsWith( 'AND SRC:PPR AND HAS_PUBLISHED_VERSION:Y', (string) $client->requests[1]['fields']['query'] );

		$by_uid = array();
		foreach ( $result->records as $r ) {
			$by_uid[ $r->uid ] = $r;
		}
		$this->assertSame( 'MED:35578298', $by_uid['PPR:PPR425959']->published_version_uid );
		$this->assertSame( 'MED:35136951', $by_uid['PPR:PPR397928']->published_version_uid );
		$this->assertSame( '', $by_uid['PPR:PPR431838']->published_version_uid );
		$this->assertSame( 'Research Square', $by_uid['PPR:PPR425959']->preprint_server, 'Lite fields kept' );
	}

	public function test_default_options_make_one_request(): void {
		$client = new FakeClient( array( self::fixture( 'europepmc/lite-preprints-md-2021.json' ) ) );
		( new EuropePmcSource( $client ) )->search( 'q', new SearchOptions( max_results: 10 ) );
		$this->assertCount( 1, $client->requests, 'Hiding published preprints is done in the query, not with an extra request' );
	}

	public function test_fetch_by_ids(): void {
		$client = new FakeClient( array( self::fixture( 'europepmc/lite-mixed-ids.json' ) ) );
		$ids    = Identifier::parse_list( "10.1056/NEJMoa2002276\n34930981\nPPR362717\n99999999 # not real" )['ids'];
		$result = ( new EuropePmcSource( $client ) )->fetch_by_ids( $ids );

		$this->assertSame(
			'DOI:"10.1056/nejmoa2002276" OR (EXT_ID:34930981 AND SRC:MED) OR (EXT_ID:PPR362717 AND SRC:PPR) OR (EXT_ID:99999999 AND SRC:MED)',
			$client->requests[0]['fields']['query']
		);
		$this->assertCount( 3, $result->records );
		$this->assertSame( array( 'No record found for 99999999.' ), $result->warnings );
	}

	public function test_fetch_by_ids_with_nothing_makes_no_request(): void {
		$client = new FakeClient( array() );
		$result = ( new EuropePmcSource( $client ) )->fetch_by_ids( array() );
		$this->assertSame( array(), $result->records );
		$this->assertSame( array(), $client->requests );
	}

	public function test_id_clause_for_pmcid(): void {
		$this->assertSame( 'PMCID:PMC7492078', EuropePmcSource::id_clause( new Identifier( Identifier::PMCID, 'PMC7492078' ) ) );
	}

	public function test_web_search_url(): void {
		$s = new EuropePmcSource( new FakeClient( array() ) );
		$this->assertSame(
			'https://europepmc.org/search?query=%28AUTH%3A%22Smith%20J%22%29%20AND%20PUB_YEAR%3A%5B2020%20TO%202024%5D',
			$s->build_web_search_url( '(AUTH:"Smith J") AND PUB_YEAR:[2020 TO 2024]' )
		);
	}
}
