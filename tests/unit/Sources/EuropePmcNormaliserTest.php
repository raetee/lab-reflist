<?php
declare(strict_types=1);

namespace LabReflist\Tests\Sources;

use LabReflist\Model\Record;
use LabReflist\Sources\EuropePmcNormaliser;
use LabReflist\Tests\TestCase;

final class EuropePmcNormaliserTest extends TestCase {

	/**
	 * @return array<string, Record>
	 */
	private function records( string $fixture ): array {
		$out = array();
		foreach ( self::json_fixture( 'europepmc/' . $fixture )['resultList']['result'] as $raw ) {
			$record = EuropePmcNormaliser::normalise( $raw );
			$this->assertNotNull( $record );
			$out[ $record->uid ] = $record;
		}
		return $out;
	}

	public function test_journal_article_from_lite(): void {
		$r = $this->records( 'lite-mixed-ids.json' )['MED:33176083'];
		$this->assertSame( 'MED', $r->source_db );
		$this->assertSame( '33176083', $r->pmid );
		$this->assertSame( 'PMC7492078', $r->pmcid );
		$this->assertSame( '10.1056/nejmoa2002276', $r->doi );
		$this->assertSame( 'Intussusception after Rotavirus Vaccine Introduction in India.', $r->title );
		$this->assertCount( 50, $r->authors, 'Lite authorString is not truncated' );
		$this->assertSame( 'Reddy SN', $r->authors[0] );
		$this->assertSame( 'Kang G', $r->authors[49], 'Trailing full stop removed' );
		$this->assertSame( 'N Engl J Med', $r->journal_abbrev );
		$this->assertSame( 2020, $r->year );
		$this->assertSame( '383', $r->volume );
		$this->assertSame( '20', $r->issue );
		$this->assertSame( '1932-1940', $r->pages );
		$this->assertSame( '2020-11-01', $r->pub_date );
		$this->assertContains( 'journal article', $r->pub_types );
		$this->assertContains( 'research support, non-u.s. gov\'t', $r->pub_types );
		$this->assertFalse( $r->is_preprint );
		$this->assertTrue( $r->is_open_access );
		$this->assertSame( 41, $r->cited_by_count );
	}

	public function test_added_date_from_first_index_date(): void {
		$this->assertSame( '2020-11-12', $this->records( 'lite-mixed-ids.json' )['MED:33176083']->added_date );
	}

	public function test_article_number_in_pages(): void {
		$r = $this->records( 'lite-mixed-ids.json' )['MED:34930981'];
		$this->assertSame( 'Sci Rep', $r->journal_abbrev );
		$this->assertSame( '24229', $r->pages );
		$this->assertCount( 8, $r->authors );
	}

	public function test_preprint_from_lite(): void {
		$r = $this->records( 'lite-mixed-ids.json' )['PPR:PPR362717'];
		$this->assertSame( 'PPR', $r->source_db );
		$this->assertSame( '', $r->pmid );
		$this->assertTrue( $r->is_preprint );
		$this->assertSame( 'Research Square', $r->preprint_server );
		$this->assertSame( '', $r->journal_abbrev );
		$this->assertSame( 2021, $r->year );
		$this->assertSame( array( 'preprint' ), $r->pub_types );
		$this->assertFalse( $r->is_open_access );
		$this->assertSame( '', $r->published_version_uid, 'Lite has no published-version link' );
	}

	public function test_preprint_servers(): void {
		$servers = array_map( static fn( Record $r ) => $r->preprint_server, $this->records( 'lite-preprints-md-2021.json' ) );
		$this->assertSame( 'medRxiv', $servers['PPR:PPR431838'] );
		$this->assertSame( 'bioRxiv', $servers['PPR:PPR413587'] );
		$this->assertSame( 'Authorea Preprints', $servers['PPR:PPR406285'] );
	}

	public function test_core_published_version_link_and_author_list(): void {
		$records = $this->records( 'core-preprints-with-published-version.json' );
		$this->assertSame( 'MED:35578298', $records['PPR:PPR425959']->published_version_uid );
		$this->assertSame( 'MED:35613260', $records['PPR:PPR413587']->published_version_uid );
		$this->assertSame( 'Matsumura T', $records['PPR:PPR425959']->authors[0] );
		$this->assertCount( 16, $records['PPR:PPR425959']->authors );
	}

	public function test_title_entities_are_decoded(): void {
		$records = $this->records( 'lite-auth-lochmuller-h-2026.json' );
		$this->assertSame(
			'Congenital-onset MLASA2 from a novel <i>YARS2</i> variant: A literature review.',
			$records['MED:40808490']->title
		);
	}

	public function test_diacritics_preserved_in_authors(): void {
		$records = $this->records( 'lite-reference-pmids.json' );
		$this->assertContains( 'Lochmüller H', $records['MED:42935765']->authors );
		$this->assertSame( 'Côté C', $records['MED:42925768']->authors[0] );
	}

	public function test_missing_id_returns_null(): void {
		$this->assertNull( EuropePmcNormaliser::normalise( array( 'source' => 'MED' ) ) );
		$this->assertNull( EuropePmcNormaliser::normalise( array( 'id' => '1' ) ) );
	}

	public function test_minimal_record_has_safe_defaults(): void {
		$r = EuropePmcNormaliser::normalise(
			array(
				'id'                   => '1',
				'source'               => 'med',
				'pubYear'              => 'n/a',
				'firstPublicationDate' => '2020',
			)
		);
		$this->assertNotNull( $r );
		$this->assertSame( 'MED:1', $r->uid );
		$this->assertNull( $r->year );
		$this->assertSame( '', $r->pub_date );
		$this->assertSame( array(), $r->authors );
		$this->assertNull( $r->is_open_access );
		$this->assertNull( $r->cited_by_count );
	}
}
