<?php
/**
 * Small text helpers shared by normalisers. Pure PHP, no WordPress calls.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Support;

/**
 * Static helpers.
 */
final class Text {

	/**
	 * Decodes HTML entities (once) and collapses whitespace. Inline tags are kept; they are
	 * sanitised with wp_kses() at render time.
	 *
	 * @param string $title Raw title.
	 */
	public static function clean_title( string $title ): string {
		$title = html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $title ) );
	}

	/**
	 * Splits a delimited string into trimmed, non-empty items.
	 *
	 * @param string $text      Text.
	 * @param string $delimiter Delimiter, e.g. "," or ";".
	 * @return array<string>
	 */
	public static function split_list( string $text, string $delimiter ): array {
		return array_values(
			array_filter(
				array_map( 'trim', explode( $delimiter, $text ) ),
				static fn( string $item ): bool => '' !== $item
			)
		);
	}

	/**
	 * Lower case, without diacritics, for case- and accent-insensitive matching ("Lochmüller" → "lochmuller").
	 *
	 * @param string $text Text.
	 */
	public static function fold( string $text ): string {
		if ( class_exists( \Normalizer::class ) ) {
			$decomposed = \Normalizer::normalize( $text, \Normalizer::FORM_D );
			if ( false !== $decomposed ) {
				$text = (string) preg_replace( '/\p{Mn}+/u', '', $decomposed );
			}
		} elseif ( function_exists( 'remove_accents' ) ) {
			$text = remove_accents( $text );
		}
		// Letters that do not decompose.
		$text = strtr(
			$text,
			array(
				'ß' => 'ss',
				'ø' => 'o',
				'Ø' => 'O',
				'ł' => 'l',
				'Ł' => 'L',
				'đ' => 'd',
				'Đ' => 'D',
				'æ' => 'ae',
				'Æ' => 'AE',
				'œ' => 'oe',
				'Œ' => 'OE',
				'ı' => 'i',
			)
		);
		return mb_strtolower( $text, 'UTF-8' );
	}
}
