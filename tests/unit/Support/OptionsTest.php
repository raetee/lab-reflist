<?php
declare(strict_types=1);

namespace LabReflist\Tests\Support;

use Brain\Monkey\Functions;
use LabReflist\Support\Options;
use LabReflist\Tests\TestCase;

final class OptionsTest extends TestCase {

	/** @var array<string, mixed> */
	private array $saved = array();

	protected function setUp(): void {
		parent::setUp();
		$this->saved = array();
		Functions\when( 'get_option' )->alias(
			fn( string $name, $fallback = false ) => match ( $name ) {
				Options::OPTION => $this->saved,
				'admin_email'   => 'admin@example.org',
				default         => $fallback,
			}
		);
		Functions\when( 'sanitize_email' )->alias( 'trim' );
		Functions\when( 'is_email' )->alias( static fn( $e ) => str_contains( (string) $e, '@' ) ? $e : false );
		Functions\when( 'sanitize_text_field' )->alias( 'trim' );
		Functions\when( 'absint' )->alias( static fn( $n ): int => abs( (int) $n ) );
	}

	public function test_contact_email_falls_back_to_admin_email(): void {
		$this->assertSame( 'admin@example.org', Options::contact_email() );
		$this->saved = array( 'contact_email' => 'lab@example.org' );
		$this->assertSame( 'lab@example.org', Options::contact_email() );
	}

	public function test_empty_api_key_field_keeps_saved_key_and_clear_removes_it(): void {
		$this->saved = array( 'ncbi_api_key' => 'abc123' );
		$this->assertSame( 'abc123', Options::sanitize( array( 'ncbi_api_key' => '' ) )['ncbi_api_key'] );
		$this->assertSame( 'def456', Options::sanitize( array( 'ncbi_api_key' => ' def-456 ' ) )['ncbi_api_key'] );
		$this->assertSame( '', Options::sanitize( array( 'ncbi_api_key_clear' => '1' ) )['ncbi_api_key'] );
	}

	public function test_numbers_are_clamped_and_bad_values_reset(): void {
		$out = Options::sanitize(
			array(
				'contact_email'   => 'not-an-email',
				'max_results_cap' => '50000',
				'http_timeout'    => '1',
				'default_refresh' => 'hourly',
			)
		);
		$this->assertSame( '', $out['contact_email'] );
		$this->assertSame( Options::HARD_MAX, $out['max_results_cap'] );
		$this->assertSame( 5, $out['http_timeout'] );
		$this->assertSame( 'daily', $out['default_refresh'] );
	}

	public function test_unticked_display_checkboxes_are_saved_as_off(): void {
		$out = Options::sanitize( array( 'display' => array( 'link_pubmed' => '1' ) ) );
		$this->assertFalse( $out['display']['link_doi'] );
		$this->assertTrue( $out['display']['link_pubmed'] );
		$this->assertFalse( $out['load_css'] );
	}

	public function test_shared_views_are_sanitised_and_read_back(): void {
		$out = Options::sanitize(
			array(
				'display'      => array(
					'layout'        => 'p',
					'authors_shown' => '3',
				),
				'shared_views' => array(
					array(
						'name'     => 'Sidebar',
						'limit'    => '5',
						'link_doi' => '1',
					),
					array(
						'name'   => 'Gone',
						'delete' => '1',
					),
					'new' => array( 'name' => '' ),
				),
			)
		);

		$this->assertCount( 1, $out['shared_views'] );
		$sidebar = $out['shared_views'][0];
		$this->assertSame( 'sidebar', $sidebar['slug'] );
		$this->assertSame( 5, $sidebar['limit'] );
		$this->assertTrue( $sidebar['link_doi'] );
		$this->assertFalse( $sidebar['link_pubmed'], 'An unticked checkbox in a shared view is off' );
		$this->assertSame( 'p', $sidebar['layout'], 'Keys the form did not send take the display defaults' );
		$this->assertSame( 3, $sidebar['authors_shown'] );

		$this->saved = $out;
		$this->assertSame( $out['shared_views'], Options::shared_views() );
	}

	public function test_shared_view_keys_never_saved_take_the_display_defaults(): void {
		$this->saved = array(
			'display'      => array( 'authors_shown' => 2 ),
			'shared_views' => array( array( 'name' => 'Old' ) ),
		);

		$views = Options::shared_views();
		$this->assertSame( 2, $views[0]['authors_shown'] );
		$this->assertSame( 0, $views[0]['limit'] );
		$this->assertSame( array(), Options::sanitize( array() )['shared_views'] );
	}
}
