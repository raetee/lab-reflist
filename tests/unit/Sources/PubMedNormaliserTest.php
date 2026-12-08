<?php
declare(strict_types=1);

namespace LabReflist\Tests\Sources;

use LabReflist\Model\Record;
use LabReflist\Sources\PubMedNormaliser;
use LabReflist\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PubMedNormaliserTest extends TestCase {

	/**
	 * @return array<string, Record>
	 */
	private function records( string $fixture ): array {
		$result = self::json_fixture( 'pubmed/' . $fixture )['result'];
		$out    = array();
		foreach ( $result['uids'] as $uid ) {
			$record = PubMedNormaliser::normalise( $result[ $uid ] );
			if ( null !== $record ) {
				$out[ $record->pmid ] = $record;
			}
		}
		return $out;
	}

	public function test_journal_article(): void {
		$r = $this->records( 'esummary-mixed.json' )['33176083'];
		$this->assertSame( 'MED:33176083', $r->uid );
		$this->assertSame( 'MED', $r->source_db );
		$this->assertSame( 'PMC7492078', $r->pmcid );
		$this->assertSame( '10.1056/NEJMoa2002276', $r->doi );
		$this->assertSame( 'Intussusception after Rotavirus Vaccine Introduction in India.', $r->title );
		$this->assertCount( 50, $r->authors );
		$this->assertSame( 'Reddy SN', $r->authors[0] );
		$this->assertSame( 'N Engl J Med', $r->journal_abbrev );
		$this->assertSame( 'The New England journal of medicine', $r->journal_full );
		$this->assertSame( 2020, $r->year );
		$this->assertSame( '383', $r->volume );
		$this->assertSame( '20', $r->issue );
		$this->assertSame( '1932-1940', $r->pages );
		$this->assertSame( '2020-11-12', $r->pub_date );
		$this->assertSame( array( 'journal article', 'multicenter study', 'research support, non-u.s. gov\'t' ), $r->pub_types );
		$this->assertFalse( $r->is_preprint );
		$this->assertNull( $r->is_open_access );
		$this->assertNull( $r->cited_by_count );
	}

	public function test_preprint_with_published_version(): void {
		$r = $this->records( 'esummary-mixed.json' )['38746462'];
		$this->assertTrue( $r->is_preprint );
		$this->assertSame( 'medRxiv', $r->preprint_server );
		$this->assertSame( 'MED:40138663', $r->published_version_uid );
		$this->assertCount( 57, $r->authors, 'Collective author names are kept' );
	}

	public function test_preprint_without_published_version(): void {
		$r = $this->records( 'esummary-mixed.json' )['43134323'];
		$this->assertTrue( $r->is_preprint );
		$this->assertSame( 'bioRxiv', $r->preprint_server );
		$this->assertSame( '', $r->published_version_uid );
	}

	public function test_erratum_is_typed_and_not_linked_as_published_version(): void {
		$r = $this->records( 'esummary-mixed.json' )['43133586'];
		$this->assertSame( array( 'published erratum' ), $r->pub_types );
		$this->assertSame( '', $r->published_version_uid, '"Erratum for" is not a preprint link' );
	}

	public function test_invalid_id_entry_is_skipped(): void {
		$records = $this->records( 'esummary-invalid-id.json' );
		$this->assertArrayHasKey( '1', $records );
		$this->assertArrayNotHasKey( '99999999999', $records );
	}

	public function test_epub_date_preferred_for_sorting_but_year_from_print_date(): void {
		$r = $this->records( 'esummary-reference-pmids.json' )['43131495'];
		$this->assertSame( 2027, $r->year, 'Print year (pubdate 2027 Feb) is the citation year' );
		$this->assertSame( '2026-12-03', $r->pub_date, 'Electronic date used for sorting' );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function dates(): array {
		return array(
			'full'     => array( '2026 Dec 3', '2026-12-03' ),
			'month'    => array( '2026 Dec', '2026-12-01' ),
			'range'    => array( '2026 Nov-Dec', '2026-11-01' ),
			'season'   => array( '2026 Spring', '2026-01-01' ),
			'year'     => array( '2026', '2026-01-01' ),
			'empty'    => array( '', '' ),
			'garbage'  => array( 'unknown', '' ),
			'longname' => array( '2026 September 9', '2026-09-09' ),
		);
	}

	public function test_added_date_from_entrez_history(): void {
		$this->assertSame( '2020-11-11', $this->records( 'esummary-mixed.json' )['33176083']->added_date );
	}

	#[DataProvider( 'dates' )]
	public function test_parse_date( string $in, string $out ): void {
		$this->assertSame( $out, PubMedNormaliser::parse_date( $in ) );
	}
}
