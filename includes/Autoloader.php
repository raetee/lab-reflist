<?php
/**
 * Minimal PSR-4 autoloader, so the plugin needs no Composer at runtime.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist;

/**
 * Maps LabReflist\Foo\Bar to includes/Foo/Bar.php.
 */
final class Autoloader {

	/**
	 * Registers the autoloader for one namespace prefix.
	 *
	 * @param string $prefix   Namespace prefix including the trailing backslash.
	 * @param string $base_dir Directory with a trailing slash.
	 */
	public static function register( string $prefix, string $base_dir ): void {
		spl_autoload_register(
			static function ( string $class_name ) use ( $prefix, $base_dir ): void {
				if ( ! str_starts_with( $class_name, $prefix ) ) {
					return;
				}
				$relative = substr( $class_name, strlen( $prefix ) );
				$file     = $base_dir . str_replace( '\\', '/', $relative ) . '.php';
				if ( is_readable( $file ) ) {
					require $file;
				}
			}
		);
	}
}
