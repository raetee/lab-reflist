<?php
/**
 * Decides which author names to highlight. Matching ignores case, diacritics and extra spaces.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Render;

use LabReflist\Support\Text;

/**
 * "Lochmuller H" matches "Lochmüller H" and "LOCHMULLER  H", but not "Lochmuller HM": list each form
 * you want highlighted.
 */
final class AuthorHighlighter {

	/**
	 * Folded names to highlight.
	 *
	 * @var array<string, true>
	 */
	private array $names = array();

	/**
	 * Constructor.
	 *
	 * @param array<string> $names Name forms as entered by the editor.
	 */
	public function __construct( array $names ) {
		foreach ( $names as $name ) {
			$key = self::key( $name );
			if ( '' !== $key ) {
				$this->names[ $key ] = true;
			}
		}
	}

	/**
	 * Whether an author name should be highlighted.
	 *
	 * @param string $author Author display name.
	 */
	public function matches( string $author ): bool {
		return isset( $this->names[ self::key( $author ) ] );
	}

	/**
	 * Matching key: folded, punctuation removed, single spaces.
	 *
	 * @param string $name Name.
	 */
	private static function key( string $name ): string {
		$name = (string) preg_replace( '/[.,]/', ' ', Text::fold( $name ) );
		return trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
	}
}
