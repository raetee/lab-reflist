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

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- WordPress core constants, stubbed for tests.
foreach ( array(
	'MINUTE_IN_SECONDS' => 60,
	'HOUR_IN_SECONDS'   => 3600,
	'DAY_IN_SECONDS'    => 86400,
	'WEEK_IN_SECONDS'   => 604800,
) as $labrl_name => $labrl_value ) {
	if ( ! defined( $labrl_name ) ) {
		define( $labrl_name, $labrl_value );
	}
}
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals

if ( ! class_exists( 'WP_Post' ) ) {
	// phpcs:disable
	final class WP_Post {
		public int $ID             = 0;
		public string $post_type   = 'post';
		public string $post_status = 'publish';
		public string $post_name   = '';
		public string $post_title  = '';
		public function __construct( array $props = array() ) {
			foreach ( $props as $key => $value ) {
				$this->$key = $value;
			}
		}
	}
	// phpcs:enable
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
