<?php
declare(strict_types=1);

namespace LabReflist\Tests\Block;

use Brain\Monkey\Functions;
use LabReflist\Block\Block;
use LabReflist\Tests\TestCase;

final class BlockTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_title' )->alias( static fn( $s ): string => strtolower( trim( (string) $s ) ) );
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'get_block_wrapper_attributes' )->justReturn( 'class="wp-block-lab-reflist-list"' );
	}

	public function test_a_block_without_a_list_renders_only_a_comment_for_visitors(): void {
		$this->assertSame( '<!-- lab-reflist: list not found -->', Block::render( array() ) );
		$this->assertSame( '<!-- lab-reflist: list not found -->', Block::render( 'not an array' ) );
	}

	public function test_editors_see_the_notice_inside_the_block_wrapper(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		$html = Block::render( array( 'list' => '' ) );
		$this->assertStringStartsWith( '<div class="wp-block-lab-reflist-list"><p class="labrl-notice">', $html );
	}
}
