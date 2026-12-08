<?php
declare(strict_types=1);

namespace LabReflist\Tests\Frontend;

use Brain\Monkey\Functions;
use LabReflist\Frontend\ShortcodeAtts;
use LabReflist\Tests\TestCase;

final class ShortcodeAttsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_text_field' )->alias( static fn( $s ): string => trim( strip_tags( (string) $s ) ) );
	}

	public function test_no_attributes_means_no_overrides(): void {
		$this->assertSame( array(), ShortcodeAtts::parse( array() ) );
		$this->assertSame( array(), ShortcodeAtts::parse( array( 'list' => 'my-list' ) ) );
	}

	public function test_numbers_and_layout(): void {
		$out = ShortcodeAtts::parse(
			array(
				'limit'  => '11',
				'show'   => ' 4 ',
				'layout' => 'UL',
			)
		);
		$this->assertSame( 11, $out['limit'] );
		$this->assertSame( 4, $out['initial_show'] );
		$this->assertSame( 'ul', $out['layout'] );
	}

	public function test_invalid_values_are_ignored(): void {
		$out = ShortcodeAtts::parse(
			array(
				'limit'         => '-3',
				'show'          => 'all',
				'layout'        => 'table',
				'group_by_year' => 'maybe',
				'years'         => 'recent',
				'search_link'   => array( 'yes' ),
			)
		);
		$this->assertSame( array(), $out );
	}

	public function test_yes_no_flags(): void {
		foreach ( array( 'yes', 'YES', '1', 'true', 'on' ) as $yes ) {
			$this->assertTrue( ShortcodeAtts::parse( array( 'group_by_year' => $yes ) )['group_by_year'], $yes );
		}
		foreach ( array( 'no', '0', 'false', 'Off' ) as $no ) {
			$this->assertFalse( ShortcodeAtts::parse( array( 'search_link' => $no ) )['search_link'], $no );
		}
	}

	public function test_years(): void {
		$years = static fn( string $value ) => ShortcodeAtts::parse( array( 'years' => $value ) )['years'] ?? null;
		$this->assertSame( array( 2020, 2026 ), $years( '2020-2026' ) );
		$this->assertSame( array( 2020, 2026 ), $years( '2020 - 2026' ) );
		$this->assertSame( array( 2020, 2026 ), $years( '2026-2020' ), 'Reversed range is put in order' );
		$this->assertSame( array( 2024, 2024 ), $years( '2024' ) );
		$this->assertSame( array( 2020, 9999 ), $years( '2020-' ) );
		$this->assertSame( array( 0, 2019 ), $years( '-2019' ) );
		$this->assertNull( $years( '-' ) );
		$this->assertNull( $years( '20-21' ) );
	}

	public function test_highlight_and_links(): void {
		$out = ShortcodeAtts::parse(
			array(
				'highlight' => 'Lochmüller H, , Smith J ',
				'links'     => 'DOI, pubmed',
			)
		);
		$this->assertSame( array( 'Lochmüller H', 'Smith J' ), $out['highlight'] );
		$this->assertTrue( $out['link_doi'] );
		$this->assertTrue( $out['link_pubmed'] );
		$this->assertFalse( $out['link_europepmc'] );

		$none = ShortcodeAtts::parse( array( 'links' => 'none' ) );
		$this->assertFalse( $none['link_doi'] || $none['link_europepmc'] || $none['link_pubmed'], 'links="none" turns all links off' );
	}

	public function test_search_link_text_is_sanitised(): void {
		$out = ShortcodeAtts::parse( array( 'search_link_text' => '<b>All papers</b>' ) );
		$this->assertSame( 'All papers', $out['search_link_text'] );
	}
}
