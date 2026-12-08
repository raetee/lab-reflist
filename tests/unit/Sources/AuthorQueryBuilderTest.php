<?php
declare(strict_types=1);

namespace LabReflist\Tests\Sources;

use LabReflist\Sources\AuthorQueryBuilder;
use LabReflist\Tests\TestCase;

final class AuthorQueryBuilderTest extends TestCase {

	/** @return array<string, string> */
	private static function smith_j(): array {
		return array(
			'surname'  => 'Smith',
			'initials' => 'J',
		);
	}

	public function test_europe_pmc_full_shape(): void {
		$out = AuthorQueryBuilder::build(
			'europepmc',
			array(
				'surname'      => 'Lochmüller',
				'initials'     => 'H.',
				'first_name'   => 'Hanns',
				'variants'     => "Lochmuller H\nLochmueller H",
				'orcid'        => 'https://orcid.org/0000-0002-1825-0097',
				'affiliations' => 'Ottawa, Newcastle',
				'start_year'   => '2000',
			)
		);
		$this->assertSame(
			'AUTHORID:"0000-0002-1825-0097" OR ((AUTH:"Lochmüller H" OR AUTH:"Lochmüller Hanns" OR AUTH:"Lochmuller H" OR AUTH:"Lochmueller H") AND (AFF:"Ottawa" OR AFF:"Newcastle"))',
			$out['query']
		);
		$this->assertSame( 2000, $out['year_from'] );
		$this->assertSame( array(), $out['warnings'] );
	}

	public function test_pubmed_syntax(): void {
		$out = AuthorQueryBuilder::build(
			'pubmed',
			array(
				'surname'    => 'Smith',
				'initials'   => 'J',
				'first_name' => 'Jane',
				'topics'     => 'muscular dystrophy',
				'orcid'      => '0000-0002-1825-0097',
			)
		);
		$this->assertSame(
			'0000-0002-1825-0097[auid] OR (("Smith J"[au] OR "Smith, Jane"[fau]) AND "muscular dystrophy"[tiab])',
			$out['query']
		);
	}

	public function test_name_only_and_orcid_only(): void {
		$this->assertSame( 'AUTH:"Smith J"', AuthorQueryBuilder::build( 'europepmc', self::smith_j() )['query'] );
		$this->assertSame( '0000-0002-1825-0097[auid]', AuthorQueryBuilder::build( 'pubmed', array( 'orcid' => '0000-0002-1825-0097' ) )['query'] );
	}

	public function test_invalid_orcid_is_left_out_with_warning(): void {
		$out = AuthorQueryBuilder::build( 'europepmc', array_merge( self::smith_j(), array( 'orcid' => '0000-0002-1825-0098' ) ) );
		$this->assertSame( 'AUTH:"Smith J"', $out['query'] );
		$this->assertCount( 1, $out['warnings'] );
	}

	public function test_empty_input_and_surname_alone_warn(): void {
		$out = AuthorQueryBuilder::build( 'europepmc', array() );
		$this->assertSame( '', $out['query'] );
		$this->assertNotEmpty( $out['warnings'] );

		$out = AuthorQueryBuilder::build( 'europepmc', array( 'surname' => 'Smith' ) );
		$this->assertSame( 'AUTH:"Smith"', $out['query'] );
		$this->assertNotEmpty( $out['warnings'] );
	}

	public function test_quotes_and_brackets_cannot_break_the_query(): void {
		$out = AuthorQueryBuilder::build( 'pubmed', array_merge( self::smith_j(), array( 'surname' => 'Smith" OR x[au' ) ) );
		$this->assertSame( '"Smith OR x au J"[au]', $out['query'] );
	}

	public function test_bad_start_year_is_ignored(): void {
		$this->assertNull( AuthorQueryBuilder::build( 'pubmed', array_merge( self::smith_j(), array( 'start_year' => '99' ) ) )['year_from'] );
	}

	public function test_orcid_checksum(): void {
		$this->assertSame( '0000-0002-1825-0097', AuthorQueryBuilder::normalise_orcid( '0000000218250097' ) );
		$this->assertSame( '0000-0002-1694-233X', AuthorQueryBuilder::normalise_orcid( 'orcid.org/0000-0002-1694-233x' ) );
		$this->assertSame( '0000-0001-5109-3700', AuthorQueryBuilder::normalise_orcid( ' 0000-0001-5109-3700 ' ) );
		$this->assertNull( AuthorQueryBuilder::normalise_orcid( '0000-0002-1825-0098' ) );
		$this->assertNull( AuthorQueryBuilder::normalise_orcid( '0000-0002-1825' ) );
		$this->assertNull( AuthorQueryBuilder::normalise_orcid( 'not an orcid' ) );
	}
}
