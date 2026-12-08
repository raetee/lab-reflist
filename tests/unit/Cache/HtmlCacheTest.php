<?php
declare(strict_types=1);

namespace LabReflist\Tests\Cache;

use Brain\Monkey\Functions;
use LabReflist\Cache\HtmlCache;
use LabReflist\Tests\FakeWordPress;
use LabReflist\Tests\TestCase;

final class HtmlCacheTest extends TestCase {

	private string $locale = 'en_US';

	protected function setUp(): void {
		parent::setUp();
		( new FakeWordPress() )->install();
		Functions\when( 'determine_locale' )->alias( fn(): string => $this->locale );
	}

	public function test_key_is_stable_and_ignores_option_order(): void {
		$a = HtmlCache::key(
			5,
			array(
				'layout' => 'ol',
				'limit'  => 0,
			)
		);
		$b = HtmlCache::key(
			5,
			array(
				'limit'  => 0,
				'layout' => 'ol',
			)
		);
		$this->assertSame( $a, $b );
		$this->assertStringStartsWith( 'labrl_html_', $a );
		$this->assertLessThanOrEqual( 172, strlen( $a ), 'Transient names must stay short' );
	}

	public function test_key_changes_with_list_options_locale_and_flushes(): void {
		$display = array( 'layout' => 'ol' );
		$keys    = array( HtmlCache::key( 5, $display ) );
		$keys[]  = HtmlCache::key( 6, $display );
		$keys[]  = HtmlCache::key( 5, array( 'layout' => 'ul' ) );

		$this->locale = 'fr_FR';

		$keys[] = HtmlCache::key( 5, $display );

		HtmlCache::flush_list( 5 );
		$keys[] = HtmlCache::key( 5, $display );

		HtmlCache::flush_all();
		$keys[] = HtmlCache::key( 5, $display );

		$this->assertSame( $keys, array_unique( $keys ), 'Every change gives a new key' );
	}

	public function test_flush_list_leaves_other_lists_alone(): void {
		$display = array( 'layout' => 'ol' );
		$before  = HtmlCache::key( 6, $display );
		HtmlCache::flush_list( 5 );
		$this->assertSame( $before, HtmlCache::key( 6, $display ) );
	}

	public function test_get_returns_only_strings(): void {
		Functions\when( 'get_transient' )->justReturn( false );
		$this->assertNull( HtmlCache::get( 'labrl_html_x' ) );
	}
}
