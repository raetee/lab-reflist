<?php
/**
 * Global plugin settings (one autoloaded option, labrl_settings).
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Support;

use LabReflist\Model\ListSettings;

/**
 * Read, default and sanitise the global settings.
 */
final class Options {

	public const OPTION = 'labrl_settings';

	/** Absolute ceiling for "maximum results" (PubMed cannot return more than 9,999). */
	public const HARD_MAX = 9999;

	public const REFRESH_INTERVALS = array( '6h', '12h', 'daily', 'weekly' );

	/**
	 * Defaults. The contact email falls back to the site admin email at read time.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'contact_email'       => '',
			'ncbi_api_key'        => '',
			'default_refresh'     => 'daily',
			'max_results_cap'     => 1000,
			'http_timeout'        => 30,
			'load_css'            => true,
			'delete_on_uninstall' => false,
			'display'             => ListSettings::display_defaults(),
			'shared_views'        => array(),
		);
	}

	/**
	 * All settings merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		$all   = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		if ( ! is_array( $all['display'] ) ) {
			$all['display'] = ListSettings::display_defaults();
		}
		$all['display'] = array_merge( ListSettings::display_defaults(), $all['display'] );
		return $all;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * Contact email sent to the APIs: the saved one, or the site admin email.
	 */
	public static function contact_email(): string {
		$email = (string) self::get( 'contact_email' );
		return '' !== $email ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Maximum results any list may request.
	 */
	public static function max_results_cap(): int {
		return max( 1, min( self::HARD_MAX, (int) self::get( 'max_results_cap' ) ) );
	}

	/**
	 * Sanitises the settings form. An empty API key field keeps the saved key (the field is never
	 * pre-filled); the "clear key" checkbox removes it.
	 *
	 * @param mixed $input Raw form data.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = self::all();
		$out     = self::defaults();

		$email                = sanitize_email( (string) ( $input['contact_email'] ?? '' ) );
		$out['contact_email'] = is_email( $email ) ? $email : '';

		$key = sanitize_text_field( (string) ( $input['ncbi_api_key'] ?? '' ) );
		if ( ! empty( $input['ncbi_api_key_clear'] ) ) {
			$out['ncbi_api_key'] = '';
		} elseif ( '' === $key ) {
			$out['ncbi_api_key'] = (string) $current['ncbi_api_key'];
		} else {
			$out['ncbi_api_key'] = preg_replace( '/[^A-Za-z0-9]/', '', $key );
		}

		$refresh                = (string) ( $input['default_refresh'] ?? 'daily' );
		$out['default_refresh'] = in_array( $refresh, self::REFRESH_INTERVALS, true ) ? $refresh : 'daily';

		$out['max_results_cap']     = max( 1, min( self::HARD_MAX, absint( $input['max_results_cap'] ?? 1000 ) ) );
		$out['http_timeout']        = max( 5, min( 120, absint( $input['http_timeout'] ?? 30 ) ) );
		$out['load_css']            = ! empty( $input['load_css'] );
		$out['delete_on_uninstall'] = ! empty( $input['delete_on_uninstall'] );

		// An unticked checkbox is absent from the form, which means "off", not "default".
		$display = is_array( $input['display'] ?? null ) ? $input['display'] : array();
		foreach ( ListSettings::display_defaults() as $name => $default ) {
			if ( is_bool( $default ) ) {
				$display[ $name ] = ! empty( $display[ $name ] );
			}
		}
		$out['display'] = ListSettings::sanitize_display( $display );

		$shared              = ListSettings::views_input( $input['shared_views'] ?? array() );
		$out['shared_views'] = ListSettings::sanitize_views( $shared, self::shared_view_fallback( $out['display'] ) );

		return $out;
	}

	/**
	 * Views defined in Settings that every list can use (see ListSettings::resolve_view()).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function shared_views(): array {
		$all = self::all();
		return ListSettings::sanitize_views( $all['shared_views'], self::shared_view_fallback( $all['display'] ) );
	}

	/**
	 * Values for keys a shared view never saved: the display defaults, all items, all years.
	 *
	 * @param mixed $display Global display defaults.
	 * @return array<string, mixed>
	 */
	private static function shared_view_fallback( $display ): array {
		return array_merge( ListSettings::view_filter_defaults(), ListSettings::sanitize_display( is_array( $display ) ? $display : array() ) );
	}
}
