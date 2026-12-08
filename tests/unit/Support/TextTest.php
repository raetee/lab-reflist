<?php
declare(strict_types=1);

namespace LabReflist\Tests\Support;

use LabReflist\Support\Text;
use PHPUnit\Framework\TestCase;

final class TextTest extends TestCase {

	public function test_clean_title_decodes_entities_once_and_collapses_space(): void {
		$this->assertSame( 'A <i>B</i> & C', Text::clean_title( "  A &lt;i&gt;B&lt;/i&gt;\n &amp; C " ) );
		$this->assertSame( 'Smith &amp; Co', Text::clean_title( 'Smith &amp;amp; Co' ), 'Decodes one level only' );
	}

	public function test_split_list(): void {
		$this->assertSame( array( 'a', 'b c' ), Text::split_list( ' a ;; b c ; ', ';' ) );
		$this->assertSame( array(), Text::split_list( '', ',' ) );
	}

	public function test_fold(): void {
		$this->assertSame( 'lochmuller h', Text::fold( 'Lochmüller H' ) );
		$this->assertSame( 'cote c', Text::fold( 'Côté C' ) );
		$this->assertSame( 'sonmezler e', Text::fold( 'Sönmezler E' ) );
		$this->assertSame( 'hiz kurul s', Text::fold( 'Hız Kurul S' ) );
		$this->assertSame( 'strasse', Text::fold( 'Straße' ) );
		$this->assertSame( 'lochmuller h', Text::fold( "Lochmu\u{0308}ller H" ), 'Combining diaeresis' );
	}
}
