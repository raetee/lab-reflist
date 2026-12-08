<?php
/**
 * Builds a suggested author query, in either source's syntax, from simple inputs.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Sources;

/**
 * Shape of the result: ORCID OR ( names AND ( affiliations OR topics ) ). Each part is optional.
 *
 * Field tags (verified in Phase 0):
 * - Europe PMC: AUTH:"Surname Initials", AUTH:"Surname First", AUTHORID:"orcid", AFF:"…", TITLE_ABS:"…".
 * - PubMed:     "Surname Initials"[au], "Surname, First"[fau], orcid[auid], "…"[ad], "…"[tiab].
 */
final class AuthorQueryBuilder {

	/**
	 * Builds the query.
	 *
	 * @param string               $source Source id ('europepmc' or 'pubmed').
	 * @param array<string, mixed> $input  surname, initials, first_name, variants, orcid, affiliations, topics,
	 *                                     start_year. List fields accept one item per line or comma-separated.
	 * @return array{query: string, year_from: int|null, warnings: array<string>}
	 */
	public static function build( string $source, array $input ): array {
		$pubmed   = 'pubmed' === $source;
		$warnings = array();

		$surname  = self::clean( $input['surname'] ?? '' );
		$initials = str_replace( array( '.', ' ' ), '', self::clean( $input['initials'] ?? '' ) );
		$first    = self::clean( $input['first_name'] ?? '' );

		$names = array();
		if ( '' !== $surname ) {
			if ( '' !== $initials ) {
				$names[] = $pubmed ? self::tag( $surname . ' ' . $initials, 'au' ) : self::field( 'AUTH', $surname . ' ' . $initials );
			}
			if ( '' !== $first ) {
				$names[] = $pubmed ? self::tag( $surname . ', ' . $first, 'fau' ) : self::field( 'AUTH', $surname . ' ' . $first );
			}
			if ( '' === $initials && '' === $first ) {
				$names[]    = $pubmed ? self::tag( $surname, 'au' ) : self::field( 'AUTH', $surname );
				$warnings[] = __( 'A surname alone matches many people. Add initials or a first name.', 'lab-reflist' );
			}
		}
		foreach ( self::items( $input['variants'] ?? '' ) as $variant ) {
			$names[] = $pubmed ? self::tag( $variant, 'au' ) : self::field( 'AUTH', $variant );
		}
		$names = array_values( array_unique( $names ) );

		$filters = array();
		foreach ( self::items( $input['affiliations'] ?? '' ) as $aff ) {
			$filters[] = $pubmed ? self::tag( $aff, 'ad' ) : self::field( 'AFF', $aff );
		}
		foreach ( self::items( $input['topics'] ?? '' ) as $topic ) {
			$filters[] = $pubmed ? self::tag( $topic, 'tiab' ) : self::field( 'TITLE_ABS', $topic );
		}

		$core = self::group( $names );
		if ( '' !== $core && array() !== $filters ) {
			$core = $core . ' AND ' . self::group( $filters );
		}

		$orcid_clause = '';
		$orcid_raw    = self::clean( $input['orcid'] ?? '' );
		if ( '' !== $orcid_raw ) {
			$orcid = self::normalise_orcid( $orcid_raw );
			if ( null === $orcid ) {
				$warnings[] = __( 'The ORCID iD is not valid (it should look like 0000-0002-1825-0097) and was left out.', 'lab-reflist' );
			} else {
				$orcid_clause = $pubmed ? $orcid . '[auid]' : 'AUTHORID:"' . $orcid . '"';
			}
		}

		if ( '' !== $orcid_clause && '' !== $core ) {
			$query = $orcid_clause . ' OR (' . $core . ')';
		} else {
			$query = '' !== $orcid_clause ? $orcid_clause : $core;
		}
		if ( '' === $query ) {
			$warnings[] = __( 'Enter at least a surname or an ORCID iD.', 'lab-reflist' );
		}

		$year = $input['start_year'] ?? null;
		$year = is_numeric( $year ) && (int) $year >= 1800 && (int) $year <= 2200 ? (int) $year : null;

		return array(
			'query'     => $query,
			'year_from' => $year,
			'warnings'  => $warnings,
		);
	}

	/**
	 * Validates an ORCID iD (with or without the https://orcid.org/ prefix) and returns it as
	 * 0000-0000-0000-000X, or null if the format or check digit (ISO 7064 MOD 11-2) is wrong.
	 *
	 * @param string $orcid Input.
	 */
	public static function normalise_orcid( string $orcid ): ?string {
		$orcid = strtoupper( trim( $orcid ) );
		$orcid = (string) preg_replace( '~^(HTTPS?://)?(WWW\.)?ORCID\.ORG/~', '', $orcid );
		$plain = str_replace( '-', '', $orcid );
		if ( ! preg_match( '/^\d{15}[\dX]$/', $plain ) ) {
			return null;
		}
		$total  = 0;
		$digits = str_split( substr( $plain, 0, 15 ) );
		foreach ( $digits as $digit ) {
			$total = ( $total + (int) $digit ) * 2;
		}
		$check = ( 12 - ( $total % 11 ) ) % 11;
		$check = 10 === $check ? 'X' : (string) $check;
		if ( substr( $plain, 15, 1 ) !== $check ) {
			return null;
		}
		return implode( '-', str_split( $plain, 4 ) );
	}

	/**
	 * Joins clauses with OR, adding brackets when there is more than one.
	 *
	 * @param array<string> $clauses Clauses.
	 */
	private static function group( array $clauses ): string {
		if ( array() === $clauses ) {
			return '';
		}
		$joined = implode( ' OR ', $clauses );
		return count( $clauses ) > 1 ? '(' . $joined . ')' : $joined;
	}

	/**
	 * Europe PMC field clause, e.g. AUTH:"Smith J".
	 *
	 * @param string $field Field.
	 * @param string $value Value.
	 */
	private static function field( string $field, string $value ): string {
		return $field . ':"' . $value . '"';
	}

	/**
	 * PubMed tagged phrase, e.g. "Smith J"[au].
	 *
	 * @param string $value Value.
	 * @param string $tag   Tag.
	 */
	private static function tag( string $value, string $tag ): string {
		return '"' . $value . '"[' . $tag . ']';
	}

	/**
	 * Trims and removes characters that would break a quoted phrase.
	 *
	 * @param mixed $value Value.
	 */
	private static function clean( $value ): string {
		$text = is_scalar( $value ) ? (string) $value : '';
		$text = str_replace( array( '"', '[', ']', '(', ')' ), ' ', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * List items: one per line or comma-separated.
	 *
	 * @param mixed $value Value.
	 * @return array<string>
	 */
	private static function items( $value ): array {
		$text  = is_scalar( $value ) ? (string) $value : '';
		$parts = preg_split( '/[\r\n,;]+/', $text );
		$out   = array();
		foreach ( false === $parts ? array() : $parts as $part ) {
			$part = self::clean( $part );
			if ( '' !== $part ) {
				$out[] = $part;
			}
		}
		return array_values( array_unique( $out ) );
	}
}
