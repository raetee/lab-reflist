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
}
