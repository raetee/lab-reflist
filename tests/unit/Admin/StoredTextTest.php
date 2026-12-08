<?php
declare(strict_types=1);

namespace LabReflist\Tests\Admin;

use Brain\Monkey\Functions;
use LabReflist\Admin\ListEditor;
use LabReflist\Tests\TestCase;

final class StoredTextTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'number_format_i18n' )->alias( static fn( $n ): string => number_format( (float) $n ) );
	}

	public function test_says_when_the_database_found_more_than_the_list_keeps(): void {
		$this->assertSame( '77 (the first 80 of 769 found; raise "Maximum results" to keep more)', ListEditor::stored_text( 77, 769, 80 ) );
	}

	public function test_plain_count_when_everything_was_kept(): void {
		$this->assertSame( '42', ListEditor::stored_text( 42, 42, 500 ) );
		$this->assertSame( '3', ListEditor::stored_text( 3, 0, 500 ), 'Older stored results have no total' );
	}
}
