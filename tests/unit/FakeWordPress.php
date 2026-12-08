<?php
/**
 * In-memory post meta and options, wired into Brain Monkey, for tests of code that stores state.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Tests;

use Brain\Monkey\Functions;

final class FakeWordPress {

	/** @var array<int, array<string, mixed>> */
	public array $meta = array();

	/** @var array<string, mixed> */
	public array $options = array();

	/** @var array<int, \WP_Post> */
	public array $posts = array();

	/**
	 * Replaces the WordPress storage functions with in-memory versions.
	 */
	public function install(): void {
		Functions\when( 'get_post_meta' )->alias(
			fn( $id, $key = '', $single = false ) => $this->meta[ (int) $id ][ $key ] ?? ''
		);
		Functions\when( 'update_post_meta' )->alias(
			function ( $id, $key, $value ): bool {
				$this->meta[ (int) $id ][ $key ] = $value;
				return true;
			}
		);
		Functions\when( 'get_option' )->alias(
			fn( $name, $fallback = false ) => array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $fallback
		);
		Functions\when( 'add_option' )->alias(
			function ( $name, $value = '' ): bool {
				if ( array_key_exists( $name, $this->options ) ) {
					return false;
				}
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ): bool {
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			function ( $name ): bool {
				unset( $this->options[ $name ] );
				return true;
			}
		);
		Functions\when( 'get_post' )->alias( fn( $id ) => $this->posts[ (int) $id ] ?? null );
		Functions\when( 'wp_json_encode' )->alias( static fn( $data ) => json_encode( $data ) );
		Functions\when( 'sanitize_text_field' )->alias( static fn( $s ): string => trim( strip_tags( (string) $s ) ) );
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'wp_specialchars_decode' )->alias( 'htmlspecialchars_decode' );
	}
}
