<?php
/**
 * Turns Europe PMC REST records (resultType lite or core) into Record objects.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Sources;

use LabReflist\Model\Record;
use LabReflist\Support\Text;

/**
 * Stateless mapper. Field names verified against live responses on 2026-12-07 (see tests/fixtures/europepmc).
 */
final class EuropePmcNormaliser {

	/**
	 * Maps one record from resultList.result[].
	 *
	 * @param array<string, mixed> $raw Raw record.
	 * @return Record|null Null when the record lacks an id or source.
	 */
	public static function normalise( array $raw ): ?Record {
		$id  = self::str( $raw, 'id' );
		$src = strtoupper( self::str( $raw, 'source' ) );
		if ( '' === $id || '' === $src ) {
			return null;
		}

		$pub_types   = Text::split_list( strtolower( self::str( $raw, 'pubType' ) ), ';' );
		$is_preprint = 'PPR' === $src || in_array( 'preprint', $pub_types, true );

		$server = '';
		if ( $is_preprint && isset( $raw['bookOrReportDetails'] ) && is_array( $raw['bookOrReportDetails'] ) ) {
			$server = self::str( $raw['bookOrReportDetails'], 'publisher' );
		}

		$year = self::str( $raw, 'pubYear' );

		return new Record(
			uid: $src . ':' . $id,
			source_db: $src,
			pmid: self::str( $raw, 'pmid' ),
			pmcid: self::str( $raw, 'pmcid' ),
			doi: self::str( $raw, 'doi' ),
			title: Text::clean_title( self::str( $raw, 'title' ) ),
			authors: self::authors( $raw ),
			journal_abbrev: self::journal_abbrev( $raw ),
			journal_full: self::journal_full( $raw ),
			year: ctype_digit( $year ) ? (int) $year : null,
			volume: self::str( $raw, 'journalVolume' ),
			issue: self::str( $raw, 'issue' ),
			pages: self::str( $raw, 'pageInfo' ),
			pub_date: self::iso_date( self::str( $raw, 'firstPublicationDate' ) ),
			added_date: self::iso_date( self::str( $raw, 'firstIndexDate' ) ),
			pub_types: $pub_types,
			is_preprint: $is_preprint,
			preprint_server: $server,
			published_version_uid: self::published_version_uid( $raw ),
			is_open_access: isset( $raw['isOpenAccess'] ) ? 'Y' === $raw['isOpenAccess'] : null,
			cited_by_count: isset( $raw['citedByCount'] ) && is_numeric( $raw['citedByCount'] ) ? (int) $raw['citedByCount'] : null,
		);
	}

	/**
	 * Core records only: the uid of the published version of a preprint ("Preprint of" link).
	 *
	 * @param array<string, mixed> $raw Raw record.
	 */
	public static function published_version_uid( array $raw ): string {
		$list = $raw['commentCorrectionList']['commentCorrection'] ?? null;
		if ( ! is_array( $list ) ) {
			return '';
		}
		foreach ( $list as $item ) {
			if ( is_array( $item ) && 'Preprint of' === ( $item['type'] ?? '' ) ) {
				$src = strtoupper( self::str( $item, 'source' ) );
				$id  = self::str( $item, 'id' );
				if ( '' !== $src && '' !== $id ) {
					return $src . ':' . $id;
				}
			}
		}
		return '';
	}

	/**
	 * Authors in "Surname Initials" form. Prefers core's authorList; falls back to lite's authorString.
	 *
	 * @param array<string, mixed> $raw Raw record.
	 * @return array<string>
	 */
	private static function authors( array $raw ): array {
		$list = $raw['authorList']['author'] ?? null;
		if ( is_array( $list ) && array() !== $list ) {
			$names = array();
			foreach ( $list as $author ) {
				if ( ! is_array( $author ) ) {
					continue;
				}
				$name = self::str( $author, 'fullName' );
				if ( '' === $name ) {
					$name = self::str( $author, 'collectiveName' );
				}
				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
			if ( array() !== $names ) {
				return $names;
			}
		}
		// Lite: "Smith J, Jones AB, Consortium X." (one trailing full stop).
		return Text::split_list( rtrim( self::str( $raw, 'authorString' ), '.' ), ',' );
	}

	/**
	 * Journal abbreviation: lite has journalTitle; core nests it in journalInfo.journal.
	 *
	 * @param array<string, mixed> $raw Raw record.
	 */
	private static function journal_abbrev( array $raw ): string {
		$abbrev = self::str( $raw, 'journalTitle' );
		if ( '' === $abbrev && isset( $raw['journalInfo']['journal'] ) && is_array( $raw['journalInfo']['journal'] ) ) {
			$journal = $raw['journalInfo']['journal'];
			$abbrev  = self::str( $journal, 'medlineAbbreviation' );
			if ( '' === $abbrev ) {
				$abbrev = self::str( $journal, 'isoabbreviation' );
			}
		}
		return $abbrev;
	}

	/**
	 * Full journal name (core only).
	 *
	 * @param array<string, mixed> $raw Raw record.
	 */
	private static function journal_full( array $raw ): string {
		if ( isset( $raw['journalInfo']['journal'] ) && is_array( $raw['journalInfo']['journal'] ) ) {
			return self::str( $raw['journalInfo']['journal'], 'title' );
		}
		return '';
	}

	/**
	 * Keeps a date only if it looks like YYYY-MM-DD.
	 *
	 * @param string $date Date string.
	 */
	private static function iso_date( string $date ): string {
		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '';
	}

	/**
	 * Reads a scalar field as a trimmed string.
	 *
	 * @param array<mixed> $data Array.
	 * @param string       $key  Key.
	 */
	private static function str( array $data, string $key ): string {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';
	}
}
