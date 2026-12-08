<?php
/**
 * An identifier from an "always include" / "always exclude" box: PMID, PMCID, DOI or Europe PMC preprint id.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Model;

/**
 * Parses and matches identifiers. Values are stored normalised: PMCIDs and PPR ids upper case, DOIs lower case.
 */
final class Identifier {

	public const PMID  = 'pmid';
	public const PMCID = 'pmcid';
	public const DOI   = 'doi';
	public const PPR   = 'ppr';

	/**
	 * Constructor.
	 *
	 * @param string $type    One of the class constants.
	 * @param string $value   Normalised value.
	 * @param string $comment Text after "#", if any.
	 */
	public function __construct(
		public readonly string $type,
		public readonly string $value,
		public readonly string $comment = '',
	) {}

	/**
	 * Parses one line. Accepts e.g. "12345678", "PMID: 12345678", "PMC1234567", "10.1000/xyz",
	 * "doi:10.1000/xyz", "https://doi.org/10.1000/xyz", "PPR123456", each optionally followed by "# comment".
	 *
	 * @param string $line One line of user input.
	 * @return self|null Null for blank lines, comment-only lines and unrecognised input.
	 */
	public static function parse( string $line ): ?self {
		$comment = '';
		$hash    = strpos( $line, '#' );
		if ( false !== $hash ) {
			$comment = trim( substr( $line, $hash + 1 ) );
			$line    = substr( $line, 0, $hash );
		}
		$value = trim( $line );
		if ( '' === $value ) {
			return null;
		}

		// DOI, possibly as a URL or with a "doi:" prefix. DOIs always start with "10." and contain a slash.
		if ( preg_match( '~^(?:https?://(?:dx\.)?doi\.org/|doi:\s*)?(10\.\d{4,9}/\S+)$~i', $value, $m ) ) {
			return new self( self::DOI, strtolower( rtrim( $m[1], '.,;' ) ), $comment );
		}
		if ( preg_match( '~^(?:pmcid:\s*)?(PMC\d+)$~i', $value, $m ) ) {
			return new self( self::PMCID, strtoupper( $m[1] ), $comment );
		}
		if ( preg_match( '~^(PPR\d+)$~i', $value, $m ) ) {
			return new self( self::PPR, strtoupper( $m[1] ), $comment );
		}
		if ( preg_match( '~^(?:pmid:?\s*)?(\d{1,9})$~i', $value, $m ) ) {
			return new self( self::PMID, ltrim( $m[1], '0' ), $comment );
		}
		return null;
	}

	/**
	 * Parses a whole textarea, one identifier per line. Duplicates are dropped.
	 *
	 * @param string $text Textarea content.
	 * @return array{ids: array<self>, invalid: array<string>} Parsed ids, and the lines that could not be parsed.
	 */
	public static function parse_list( string $text ): array {
		$ids     = array();
		$invalid = array();
		$lines   = preg_split( '/\R/', $text );
		foreach ( false === $lines ? array() : $lines as $line ) {
			$id = self::parse( $line );
			if ( null !== $id ) {
				$ids[ $id->key() ] = $id;
				continue;
			}
			$without_comment = trim( explode( '#', $line, 2 )[0] );
			if ( '' !== $without_comment ) {
				$invalid[] = $without_comment;
			}
		}
		return array(
			'ids'     => array_values( $ids ),
			'invalid' => $invalid,
		);
	}

	/**
	 * Unique key, e.g. "pmid:12345678".
	 */
	public function key(): string {
		return $this->type . ':' . $this->value;
	}

	/**
	 * Whether this identifier refers to the given record.
	 *
	 * @param Record $record Record to test.
	 */
	public function matches( Record $record ): bool {
		return match ( $this->type ) {
			self::PMID  => $record->pmid === $this->value,
			self::PMCID => strtoupper( $record->pmcid ) === $this->value,
			self::DOI   => $record->doi_key() === $this->value,
			self::PPR   => 'PPR:' . $this->value === $record->uid,
			default     => false,
		};
	}

	/**
	 * The best identifier for a record, used by the preview's "Exclude" action.
	 * Preference: PMID, then PPR id (preprints), then DOI, then PMCID.
	 *
	 * @param Record $record Record.
	 */
	public static function for_record( Record $record ): ?self {
		if ( '' !== $record->pmid ) {
			return new self( self::PMID, $record->pmid );
		}
		if ( str_starts_with( $record->uid, 'PPR:' ) ) {
			return new self( self::PPR, substr( $record->uid, 4 ) );
		}
		if ( '' !== $record->doi ) {
			return new self( self::DOI, $record->doi_key() );
		}
		if ( '' !== $record->pmcid ) {
			return new self( self::PMCID, strtoupper( $record->pmcid ) );
		}
		return null;
	}

	/**
	 * Back to one line of text, as it would be written into the textarea.
	 */
	public function to_line(): string {
		return '' === $this->comment ? $this->value : $this->value . '  # ' . $this->comment;
	}
}
