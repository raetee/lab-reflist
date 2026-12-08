<?php
declare(strict_types=1);

namespace LabReflist\Tests\Render;

use LabReflist\Render\TitleHtml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TitleHtmlTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function titles(): array {
		return array(
			'allowed tags kept'            => array( 'Role of <i>DMD</i> in H<sub>2</sub>O', 'Role of <i>DMD</i> in H<sub>2</sub>O' ),
			'attributes removed'           => array( '<i class="x" onclick="y">Gene</i>', '<i>Gene</i>' ),
			'other tags removed'           => array( 'A <script>bad()</script> title<br/>', 'A bad() title' ),
			'stray less-than kept as text' => array( 'Effects in 2-<4-Year-Old Boys', 'Effects in 2-&lt;4-Year-Old Boys' ),
			'ampersand and quotes escaped' => array( 'R&D "quoted"', 'R&amp;D &quot;quoted&quot;' ),
			'unclosed tag closed'          => array( 'An <i>open tag', 'An <i>open tag</i>' ),
			'stray closing tag dropped'    => array( 'Text</i> here', 'Text here' ),
			'misnested tags balanced'      => array( '<b><i>x</b>y</i>', '<b><i>x</i></b>y' ),
			'upper case tag normalised'    => array( '<I>Gene</I>', '<i>Gene</i>' ),
		);
	}

	#[DataProvider( 'titles' )]
	public function test_sanitize( string $in, string $out ): void {
		$this->assertSame( $out, TitleHtml::sanitize( $in ) );
	}

	public function test_full_stop_added_once(): void {
		$this->assertSame( 'Plain title.', TitleHtml::with_full_stop( 'Plain title' ) );
		$this->assertSame( 'Done.', TitleHtml::with_full_stop( 'Done.' ) );
		$this->assertSame( 'Is it <i>real</i>?', TitleHtml::with_full_stop( 'Is it <i>real</i>?' ) );
		$this->assertSame( 'Ends in <i>italic</i>.', TitleHtml::with_full_stop( 'Ends in <i>italic</i>' ) );
		$this->assertSame( '', TitleHtml::with_full_stop( '' ) );
	}

	public function test_text_strips_tags_and_decodes(): void {
		$this->assertSame( 'R&D in <4 h', TitleHtml::text( TitleHtml::sanitize( 'R&D in <i><4 h</i>' ) ) );
	}
}
