<?php
declare(strict_types=1);

namespace LabReflist\Tests\Model;

use LabReflist\Model\Identifier;
use LabReflist\Model\Record;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IdentifierTest extends TestCase {

	/**
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function valid_lines(): array {
		return array(
			'bare pmid'          => array( '12345678', 'pmid', '12345678', '' ),
			'pmid with comment'  => array( '12345678  # different J Smith', 'pmid', '12345678', 'different J Smith' ),
			'pmid prefix'        => array( 'PMID: 12345678', 'pmid', '12345678', '' ),
			'pmid leading zeros' => array( '0012345', 'pmid', '12345', '' ),
			'pmcid lower'        => array( 'pmc7492078', 'pmcid', 'PMC7492078', '' ),
			'pmcid prefix'       => array( 'PMCID: PMC7492078', 'pmcid', 'PMC7492078', '' ),
			'doi'                => array( '10.1056/NEJMoa2002276', 'doi', '10.1056/nejmoa2002276', '' ),
			'doi prefix'         => array( 'doi:10.1056/NEJMoa2002276', 'doi', '10.1056/nejmoa2002276', '' ),
			'doi url'            => array( 'https://doi.org/10.1056/NEJMoa2002276', 'doi', '10.1056/nejmoa2002276', '' ),
			'doi dx url'         => array( 'http://dx.doi.org/10.1000/xyz#frag', 'doi', '10.1000/xyz', 'frag' ),
			'doi trailing dot'   => array( '10.1000/xyz.', 'doi', '10.1000/xyz', '' ),
			'ppr'                => array( ' ppr362717 ', 'ppr', 'PPR362717', '' ),
		);
	}

	#[DataProvider( 'valid_lines' )]
	public function test_parse_valid( string $line, string $type, string $value, string $comment ): void {
		$id = Identifier::parse( $line );
		$this->assertNotNull( $id );
		$this->assertSame( $type, $id->type );
		$this->assertSame( $value, $id->value );
		$this->assertSame( $comment, $id->comment );
	}

	public function test_parse_rejects_blank_comment_and_junk(): void {
		$this->assertNull( Identifier::parse( '' ) );
		$this->assertNull( Identifier::parse( '   # just a note' ) );
		$this->assertNull( Identifier::parse( 'Smith J' ) );
		$this->assertNull( Identifier::parse( '1234567890' ) ); // PMIDs have at most 9 digits.
		$this->assertNull( Identifier::parse( '11.1000/notadoi' ) );
	}

	public function test_parse_list_dedupes_and_reports_invalid(): void {
		$text   = "12345678 # a\n\n12345678\r\nPMC1\nnot an id # x\n  # comment only\n10.1/abc";
		$parsed = Identifier::parse_list( $text );
		$this->assertSame( array( 'pmid:12345678', 'pmcid:PMC1' ), array_map( static fn( Identifier $i ) => $i->key(), array_slice( $parsed['ids'], 0, 2 ) ) );
		$this->assertCount( 2, $parsed['ids'] );
		$this->assertSame( array( 'not an id', '10.1/abc' ), $parsed['invalid'] );
	}

	public function test_matches(): void {
		$record = new Record( uid: 'MED:33176083', pmid: '33176083', pmcid: 'PMC7492078', doi: '10.1056/NEJMoa2002276' );
		$this->assertTrue( Identifier::parse( '33176083' )?->matches( $record ) );
		$this->assertTrue( Identifier::parse( 'pmc7492078' )?->matches( $record ) );
		$this->assertTrue( Identifier::parse( '10.1056/nejmoa2002276' )?->matches( $record ) );
		$this->assertFalse( Identifier::parse( '1' )?->matches( $record ) );
		$this->assertTrue( Identifier::parse( 'PPR362717' )?->matches( new Record( uid: 'PPR:PPR362717' ) ) );
	}

	public function test_for_record_preference(): void {
		$this->assertSame( 'pmid:5', Identifier::for_record( new Record( uid: 'MED:5', pmid: '5', doi: '10.1/x' ) )?->key() );
		$this->assertSame( 'ppr:PPR9', Identifier::for_record( new Record( uid: 'PPR:PPR9', doi: '10.1/x' ) )?->key() );
		$this->assertSame( 'doi:10.1/x', Identifier::for_record( new Record( uid: 'AGR:1', doi: '10.1/X' ) )?->key() );
		$this->assertSame( 'pmcid:PMC3', Identifier::for_record( new Record( uid: 'PMC:PMC3', pmcid: 'PMC3' ) )?->key() );
		$this->assertNull( Identifier::for_record( new Record( uid: 'X:1' ) ) );
	}

	public function test_to_line(): void {
		$this->assertSame( '123  # note', Identifier::parse( '123 #note' )?->to_line() );
		$this->assertSame( '123', Identifier::parse( '123' )?->to_line() );
	}
}
