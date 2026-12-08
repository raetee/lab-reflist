<?php
/**
 * Turns [lab_reflist] attributes into display overrides.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Frontend;

use LabReflist\Model\ListSettings;

/**
 * Every attribute is optional and falls back to the list's own settings. Values that cannot be
 * understood are ignored rather than breaking the page.
 */
final class ShortcodeAtts {

	private const LINKS = array( 'doi', 'europepmc', 'pubmed' );

	/**
	 * Parses attributes.
	 *
	 * @param array<string, mixed> $atts Attributes as given by WordPress (keys lower-cased).
	 * @return array<string, mixed> Display overrides: limit, initial_show, layout, group_by_year, years,
	 *                              highlight, link_doi, link_europepmc, link_pubmed, search_link,
	 *                              search_link_text. Only keys that were given (and valid) are returned.
	 */
	public static function parse( array $atts ): array {
		$out = array();
		$str = static fn( string $key ): ?string => isset( $atts[ $key ] ) && is_scalar( $atts[ $key ] ) ? trim( (string) $atts[ $key ] ) : null;

		$limit = $str( 'limit' );
		if ( null !== $limit && ctype_digit( $limit ) ) {
			$out['limit'] = (int) $limit;
		}
		$show = $str( 'show' );
		if ( null !== $show && ctype_digit( $show ) ) {
			$out['initial_show'] = (int) $show;
		}
		$layout = $str( 'layout' );
		if ( null !== $layout && in_array( strtolower( $layout ), ListSettings::LAYOUTS, true ) ) {
			$out['layout'] = strtolower( $layout );
		}
		foreach ( array( 'group_by_year', 'search_link' ) as $key ) {
			$flag = self::yes_no( $str( $key ) );
			if ( null !== $flag ) {
				$out[ $key ] = $flag;
			}
		}
		$years = self::years( $str( 'years' ) );
		if ( null !== $years ) {
			$out['years'] = $years;
		}
		$highlight = $str( 'highlight' );
		if ( null !== $highlight ) {
			$out['highlight'] = array_values( array_filter( array_map( 'trim', explode( ',', $highlight ) ), static fn( string $name ): bool => '' !== $name ) );
		}
		$links = $str( 'links' );
		if ( null !== $links ) {
			$wanted = array_map( 'trim', explode( ',', strtolower( $links ) ) );
			foreach ( self::LINKS as $link ) {
				$out[ 'link_' . $link ] = in_array( $link, $wanted, true );
			}
		}
		$text = $str( 'search_link_text' );
		if ( null !== $text ) {
			$out['search_link_text'] = sanitize_text_field( $text );
		}
		return $out;
	}

	/**
	 * "yes"/"no" (also 1/0, true/false, on/off) as a boolean; null if not recognised.
	 *
	 * @param string|null $value Value.
	 */
	private static function yes_no( ?string $value ): ?bool {
		$value = strtolower( (string) $value );
		if ( in_array( $value, array( 'yes', '1', 'true', 'on' ), true ) ) {
			return true;
		}
		if ( in_array( $value, array( 'no', '0', 'false', 'off' ), true ) ) {
			return false;
		}
		return null;
	}

	/**
	 * "2020-2026", "2020", "2020-" or "-2026" as an inclusive [from, to] pair; null if not recognised.
	 *
	 * @param string|null $value Value.
	 * @return array{0: int, 1: int}|null
	 */
	private static function years( ?string $value ): ?array {
		if ( null === $value || ! preg_match( '/^(\d{4})?\s*(-?)\s*(\d{4})?$/', $value, $m ) ) {
			return null;
		}
		$first  = $m[1];
		$dash   = $m[2];
		$second = $m[3] ?? '';
		if ( '' === $first && '' === $second ) {
			return null;
		}
		$from = '' === $first ? 0 : (int) $first;
		$to   = (int) $second;
		if ( '' === $second ) {
			$to = '' === $dash ? $from : 9999;
		}
		return $from <= $to ? array( $from, $to ) : array( $to, $from );
	}
}
