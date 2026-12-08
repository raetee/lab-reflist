<?php
declare(strict_types=1);

namespace LabReflist\Tests\Model;

use LabReflist\Model\Record;
use PHPUnit\Framework\TestCase;

final class RecordTest extends TestCase {

	private function sample(): Record {
		return new Record(
			uid: 'MED:33176083',
			source_db: 'MED',
			pmid: '33176083',
			pmcid: 'PMC7492078',
			doi: '10.1056/NEJMoa2002276',
			title: 'Intussusception after Rotavirus Vaccine Introduction in India.',
			authors: array( 'Reddy SN', 'Nair NP' ),
			journal_abbrev: 'N Engl J Med',
			year: 2020,
			volume: '383',
			issue: '20',
			pages: '1932-1940',
			pub_date: '2020-11-01',
			pub_types: array( 'journal article' ),
			is_open_access: true,
			cited_by_count: 41,
		);
	}

	public function test_round_trip_through_array_and_json(): void {
		$record = $this->sample();
		$json   = json_encode( $record->to_array(), JSON_THROW_ON_ERROR );
		$back   = Record::from_array( json_decode( $json, true, 64, JSON_THROW_ON_ERROR ) );
		$this->assertEquals( $record, $back );
	}

	public function test_from_array_tolerates_missing_and_wrong_types(): void {
		$record = Record::from_array(
			array(
				'uid'      => 'PPR:PPR1',
				'year'     => '2021',
				'authors'  => array( 'A B', array( 'nested' ), 3 ),
				'unknown'  => 'ignored',
				'pmid'     => null,
			)
		);
		$this->assertSame( 2021, $record->year );
		$this->assertSame( array( 'A B', '3' ), $record->authors );
		$this->assertSame( '', $record->pmid );
		$this->assertNull( $record->is_open_access );
		$this->assertFalse( $record->is_preprint );
	}

	public function test_urls(): void {
		$this->assertSame(
			array(
				'doi'       => 'https://doi.org/10.1056/NEJMoa2002276',
				'europepmc' => 'https://europepmc.org/article/MED/33176083',
				'pubmed'    => 'https://pubmed.ncbi.nlm.nih.gov/33176083/',
			),
			$this->sample()->urls()
		);
	}

	public function test_preprint_urls_have_no_pubmed_link(): void {
		$record = new Record( uid: 'PPR:PPR362717', source_db: 'PPR', doi: '10.21203/rs.3.rs-561209/v1' );
		$this->assertSame(
			array(
				'doi'       => 'https://doi.org/10.21203/rs.3.rs-561209/v1',
				'europepmc' => 'https://europepmc.org/article/PPR/PPR362717',
			),
			$record->urls()
		);
	}

	public function test_doi_key_is_lower_case_and_author_string(): void {
		$record = $this->sample();
		$this->assertSame( '10.1056/nejmoa2002276', $record->doi_key() );
		$this->assertSame( 'Reddy SN, Nair NP', $record->author_string() );
	}

	public function test_with_returns_changed_copy(): void {
		$record  = $this->sample();
		$changed = $record->with( array( 'published_version_uid' => 'MED:1' ) );
		$this->assertSame( 'MED:1', $changed->published_version_uid );
		$this->assertSame( '', $record->published_version_uid );
		$this->assertSame( $record->authors, $changed->authors );
	}
}
