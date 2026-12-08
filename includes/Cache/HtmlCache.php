<?php
/**
 * Cache of rendered list HTML (transients). Rebuilt from the stored results whenever it is missing.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Cache;

/**
 * Keys combine the list id, a per-list and a site-wide "generation" number, the plugin version, the
 * locale and the display options. Clearing a cache means increasing a generation number: old entries
 * are then never read again and expire on their own.
 */
final class HtmlCache {

	public const GEN_OPTION = 'labrl_cache_gen';
	public const GEN_META   = '_labrl_cache_gen';

	private const TTL = WEEK_IN_SECONDS;

	/**
	 * Transient key for a list rendered with these display options.
	 *
	 * @param int                  $post_id List post id.
	 * @param array<string, mixed> $display Display options, including shortcode overrides.
	 */
	public static function key( int $post_id, array $display ): string {
		ksort( $display );
		$parts = array(
			$post_id,
			(int) get_post_meta( $post_id, self::GEN_META, true ),
			(int) get_option( self::GEN_OPTION, 0 ),
			LABRL_VERSION,
			determine_locale(),
			$display,
		);
		return 'labrl_html_' . md5( (string) wp_json_encode( $parts ) );
	}

	/**
	 * Cached HTML, or null.
	 *
	 * @param string $key Key from key().
	 */
	public static function get( string $key ): ?string {
		$html = get_transient( $key );
		return is_string( $html ) ? $html : null;
	}

	/**
	 * Stores HTML.
	 *
	 * @param string $key  Key from key().
	 * @param string $html HTML.
	 */
	public static function set( string $key, string $html ): void {
		set_transient( $key, $html, self::TTL );
	}

	/**
	 * Invalidates one list's cached HTML.
	 *
	 * @param int $post_id List post id.
	 */
	public static function flush_list( int $post_id ): void {
		update_post_meta( $post_id, self::GEN_META, (int) get_post_meta( $post_id, self::GEN_META, true ) + 1 );
	}

	/**
	 * Invalidates all cached list HTML.
	 */
	public static function flush_all(): void {
		update_option( self::GEN_OPTION, (int) get_option( self::GEN_OPTION, 0 ) + 1, true );
	}
}
