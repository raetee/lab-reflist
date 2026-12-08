<?php
/**
 * Base test case: Brain Monkey set-up and fixture helpers.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;

abstract class TestCase extends \PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Raw fixture body.
	 */
	protected static function fixture( string $path ): string {
		$file = dirname( __DIR__ ) . '/fixtures/' . $path;
		$body = file_get_contents( $file );
		self::assertIsString( $body, "Missing fixture $path" );
		return $body;
	}

	/**
	 * Decoded JSON fixture.
	 *
	 * @return array<string, mixed>
	 */
	protected static function json_fixture( string $path ): array {
		$data = json_decode( self::fixture( $path ), true, 64, JSON_THROW_ON_ERROR );
		self::assertIsArray( $data );
		return $data;
	}
}
