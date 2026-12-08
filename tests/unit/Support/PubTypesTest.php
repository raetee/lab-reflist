<?php
declare(strict_types=1);

namespace LabReflist\Tests\Support;

use LabReflist\Model\Record;
use LabReflist\Support\PubTypes;
use LabReflist\Tests\TestCase;

final class PubTypesTest extends TestCase {

	public function test_every_group_has_a_label_and_lower_case_names(): void {
		$this->assertSame( array_keys( PubTypes::GROUPS ), array_keys( PubTypes::labels() ) );
		foreach ( PubTypes::GROUPS as $names ) {
			foreach ( $names as $name ) {
				$this->assertSame( strtolower( $name ), $name );
			}
		}
	}

	public function test_default_groups_cover_both_sources_spellings(): void {
		$names = PubTypes::excluded_names( PubTypes::DEFAULT_EXCLUDED );
		foreach ( array( 'published erratum', 'correction', 'retraction notice', 'retraction of publication' ) as $name ) {
			$this->assertArrayHasKey( $name, $names );
		}
	}

	public function test_excluded_type_is_case_insensitive(): void {
		$names = PubTypes::excluded_names( array( 'errata' ), array( ' Clinical Trial Protocol ', '' ) );
		$this->assertSame( 'Published Erratum', PubTypes::excluded_type( new Record( uid: 'MED:1', pub_types: array( 'Journal Article', 'Published Erratum' ) ), $names ) );
		$this->assertSame( 'clinical trial protocol', PubTypes::excluded_type( new Record( uid: 'MED:2', pub_types: array( 'clinical trial protocol' ) ), $names ) );
		$this->assertSame( '', PubTypes::excluded_type( new Record( uid: 'MED:3', pub_types: array( 'journal article' ) ), $names ) );
		$this->assertArrayNotHasKey( '', $names );
	}
}
