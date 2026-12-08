<?php
/**
 * PHPUnit bootstrap: Composer's dev autoloader plus a minimal WP_Error stand-in.
 * No WordPress install is loaded; tests that touch WP functions use Brain Monkey.
 *
 * @package LabReflist
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress core constant, stubbed for tests.
}
if ( ! defined( 'LABRL_VERSION' ) ) {
	define( 'LABRL_VERSION', '0.0.0-test' );
}

if ( ! class_exists( 'WP_Error' ) ) {
	// phpcs:disable
	class WP_Error {
		public function __construct( private string $code = '', private string $message = '' ) {}
		public function get_error_message(): string {
			return $this->message;
		}
		public function get_error_code(): string {
			return $this->code;
		}
	}
	// phpcs:enable
}
