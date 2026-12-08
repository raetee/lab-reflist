<?php
/**
 * Turns PubMed esummary (JSON, version 2.0) document summaries into Record objects.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Sources;

use LabReflist\Model\Record;
use LabReflist\Support\Text;

/**
 * Stateless mapper. Field names verified against live responses on 2026-12-07 (see tests/fixtures/pubmed).
 */
final class PubMedNormaliser {

	private const MONTHS = array(
		'jan' => 1,
		'feb' => 2,
		'mar' => 3,
		'apr' => 4,
		'may' => 5,
		'jun' => 6,
		'jul' => 7,
		'aug' => 8,
		'sep' => 9,
		'oct' => 10,
		'nov' => 11,
		'dec' => 12,
	);

	/**
	 * Maps one document summary from result[uid].
	 *
	 * @param array<string, mixed> $raw Raw summary.
	 * @return Record|null Null when the summary has no uid or is an error entry.
	 */
	public static function normalise( array $raw ): ?Record {
		$pmid = self::str( $raw, 'uid' );
		if ( '' === $pmid || isset( $raw['error'] ) ) {
			return null;
		}

		$ids = array();
		foreach ( is_array( $raw['articleids'] ?? null ) ? $raw['articleids'] : array() as $article_id ) {
			if ( is_array( $article_id ) ) {
				$ids[ self::str( $article_id, 'idtype' ) ] = self::str( $article_id, 'value' );
			}
		}

		$pub_types = array();
		foreach ( is_array( $raw['pubtype'] ?? null ) ? $raw['pubtype'] : array() as $type ) {
			if ( is_string( $type ) && '' !== trim( $type ) ) {
				$pub_types[] = strtolower( trim( $type ) );
			}
		}
		$is_preprint = in_array( 'preprint', $pub_types, true );

		$pubdate = self::str( $raw, 'pubdate' );
		$year    = preg_match( '/^(\d{4})/', $pubdate, $m ) ? (int) $m[1] : null;

		// For sorting, prefer the electronic date: closest to Europe PMC's firstPublicationDate.
		$pub_date = self::parse_date( self::str( $raw, 'epubdate' ) );
		if ( '' === $pub_date ) {
			$pub_date = self::parse_date( $pubdate );
		}

		return new Record(
			uid: 'MED:' . $pmid,
			source_db: 'MED',
			pmid: $pmid,
			pmcid: strtoupper( $ids['pmc'] ?? '' ),
			doi: $ids['doi'] ?? '',
			title: Text::clean_title( self::str( $raw, 'title' ) ),
			authors: self::authors( $raw ),
			journal_abbrev: self::str( $raw, 'source' ),
			journal_full: self::str( $raw, 'fulljournalname' ),
			year: $year,
			volume: self::str( $raw, 'volume' ),
			issue: self::str( $raw, 'issue' ),
			pages: self::str( $raw, 'pages' ),
			pub_date: $pub_date,
			added_date: self::history_date( $raw, 'entrez' ),
			pub_types: $pub_types,
			is_preprint: $is_preprint,
			preprint_server: $is_preprint ? self::str( $raw, 'source' ) : '',
			published_version_uid: $is_preprint ? self::published_version_uid( $raw ) : '',
			is_open_access: null,
			cited_by_count: null,
		);
	}

	/**
	 * Converts PubMed dates ("2026 Dec 3", "2026 Dec", "2026 Nov-Dec", "2026 Spring", "2026") to YYYY-MM-DD.
	 * Missing month or day become 01.
	 *
	 * @param string $date PubMed date.
	 */
	public static function parse_date( string $date ): string {
		if ( ! preg_match( '/^(\d{4})(?:\s+([A-Za-z]{3})[A-Za-z]*)?(?:\s+(\d{1,2}))?/', trim( $date ), $m ) ) {
			return '';
		}
		$month = self::MONTHS[ strtolower( $m[2] ?? '' ) ] ?? 1;
		$day   = isset( $m[3] ) ? (int) $m[3] : 1;
		return sprintf( '%04d-%02d-%02d', (int) $m[1], $month, $day );
	}

	/**
	 * A date from history[] ("2020/11/11 17:16") as YYYY-MM-DD, e.g. "entrez" = date added to PubMed.
	 *
	 * @param array<string, mixed> $raw    Raw summary.
	 * @param string               $status pubstatus value.
	 */
	private static function history_date( array $raw, string $status ): string {
		foreach ( is_array( $raw['history'] ?? null ) ? $raw['history'] : array() as $entry ) {
			if ( is_array( $entry ) && ( $entry['pubstatus'] ?? '' ) === $status
				&& preg_match( '~^(\d{4})/(\d{2})/(\d{2})~', self::str( $entry, 'date' ), $m ) ) {
				return $m[1] . '-' . $m[2] . '-' . $m[3];
			}
		}
		return '';
	}

	/**
	 * Authors and collective authors, in order. Investigators and editors are skipped.
	 *
	 * @param array<string, mixed> $raw Raw summary.
	 * @return array<string>
	 */
	private static function authors( array $raw ): array {
		$names = array();
		foreach ( is_array( $raw['authors'] ?? null ) ? $raw['authors'] : array() as $author ) {
			if ( ! is_array( $author ) ) {
				continue;
			}
			$type = self::str( $author, 'authtype' );
			$name = self::str( $author, 'name' );
			if ( '' !== $name && ( 'Author' === $type || 'CollectiveName' === $type || '' === $type ) ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	/**
	 * For preprints: "Update in" reference → uid of the published version.
	 *
	 * @param array<string, mixed> $raw Raw summary.
	 */
	private static function published_version_uid( array $raw ): string {
		foreach ( is_array( $raw['references'] ?? null ) ? $raw['references'] : array() as $ref ) {
			if ( is_array( $ref ) && 'Update in' === ( $ref['reftype'] ?? '' ) && ! empty( $ref['pmid'] ) && is_scalar( $ref['pmid'] ) ) {
				return 'MED:' . (string) $ref['pmid'];
			}
		}
		return '';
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
