<?php
declare(strict_types=1);

namespace LabReflist\Tests\Render;

use LabReflist\Render\AuthorHighlighter;
use PHPUnit\Framework\TestCase;

final class AuthorHighlighterTest extends TestCase {

	public function test_matching_ignores_case_accents_and_spacing(): void {
		$h = new AuthorHighlighter( array( 'Lochmüller H', '', '  ' ) );
		$this->assertTrue( $h->matches( 'Lochmuller H' ) );
		$this->assertTrue( $h->matches( 'LOCHMÜLLER  H' ) );
		$this->assertTrue( $h->matches( 'Lochmüller H.' ) );
	}

	public function test_requires_the_same_initials(): void {
		$h = new AuthorHighlighter( array( 'Lochmuller H' ) );
		$this->assertFalse( $h->matches( 'Lochmuller HM' ) );
		$this->assertFalse( $h->matches( 'Muller H' ) );
	}

	public function test_no_names_matches_nothing(): void {
		$this->assertFalse( ( new AuthorHighlighter( array() ) )->matches( '' ) );
	}
}
