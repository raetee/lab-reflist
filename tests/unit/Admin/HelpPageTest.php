<?php
declare(strict_types=1);

namespace LabReflist\Tests\Admin;

use LabReflist\Admin\HelpPage;
use LabReflist\Tests\TestCase;

final class HelpPageTest extends TestCase {

	public function test_guide_sections_have_a_title_and_content(): void {
		$guide = HelpPage::guide();
		$this->assertNotEmpty( $guide );
		foreach ( $guide as $key => $section ) {
			$this->assertNotSame( '', $section['title'], $key );
			$this->assertNotEmpty( array_merge( $section['text'], $section['steps'] ), $key );
		}
	}

	public function test_guide_keys_do_not_clash_with_the_query_help(): void {
		$sections = ( new \ReflectionMethod( HelpPage::class, 'sections' ) )->invoke( null );
		$this->assertSame( array(), array_intersect( array_keys( HelpPage::guide() ), array_keys( $sections ) ), 'Section keys are used as anchors on the help page' );
	}
}
