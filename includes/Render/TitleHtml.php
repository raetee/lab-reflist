<?php
/**
 * Makes article titles safe to print: keeps a few inline tags, escapes everything else.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Render;

/**
 * Stricter than wp_kses() for this one job: wp_kses() drops text that merely looks like a tag, and real
 * titles contain such text (e.g. "2-<4-Year-Old Boys" after entity decoding). Here, only the allowed
 * tags survive (without attributes), other tags are removed, any other "<" is escaped, and tags are
 * balanced.
 */
final class TitleHtml {

	public const ALLOWED = array( 'i', 'em', 'b', 'strong', 'sub', 'sup' );

	/**
	 * Safe HTML for a title.
	 *
	 * @param string $title Title with entities already decoded.
	 */
	public static function sanitize( string $title ): string {
		$parts = preg_split( '~(<[^<>]*>)~', $title, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '';
		$open  = array();
		foreach ( false === $parts ? array( $title ) : $parts as $part ) {
			if ( ! preg_match( '~^<\s*(/?)\s*([a-zA-Z][a-zA-Z0-9]*)\b[^<>]*>$~', $part, $m ) ) {
				$out .= htmlspecialchars( $part, ENT_QUOTES, 'UTF-8' );
				continue;
			}
			$tag = strtolower( $m[2] );
			// Not allowed, or self-closing: drop the tag, keep surrounding text.
			if ( ! in_array( $tag, self::ALLOWED, true ) || str_ends_with( $part, '/>' ) ) {
				continue;
			}
			if ( '' === $m[1] ) {
				$out   .= '<' . $tag . '>';
				$open[] = $tag;
				continue;
			}
			// A closing tag: close everything opened since its opening tag; ignore it if never opened.
			$pos = array_search( $tag, $open, true );
			if ( false === $pos ) {
				continue;
			}
			for ( $depth = count( $open ); $depth > $pos; $depth-- ) {
				$out .= '</' . array_pop( $open ) . '>';
			}
		}
		while ( array() !== $open ) {
			$out .= '</' . array_pop( $open ) . '>';
		}
		return trim( $out );
	}

	/**
	 * Plain text of a sanitised title (for aria labels and punctuation checks).
	 *
	 * @param string $safe_html Output of sanitize().
	 */
	public static function text( string $safe_html ): string {
		return html_entity_decode( (string) preg_replace( '~</?[a-z]+>~', '', $safe_html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Ensures the title ends with exactly one terminal punctuation mark (adds "." if none).
	 *
	 * @param string $safe_html Output of sanitize().
	 */
	public static function with_full_stop( string $safe_html ): string {
		$text = rtrim( self::text( $safe_html ) );
		if ( '' === $text || preg_match( '/[.?!]$/u', $text ) ) {
			return $safe_html;
		}
		return $safe_html . '.';
	}
}
