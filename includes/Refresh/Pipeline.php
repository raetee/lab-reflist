<?php
/**
 * Turns source results into the final list: merge "always include", remove "always exclude",
 * filter publication types, de-duplicate, sort and cap.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Refresh;

use LabReflist\Model\Identifier;
use LabReflist\Model\ListSettings;
use LabReflist\Model\Record;
use LabReflist\Model\SearchOptions;
use LabReflist\Support\PubTypes;
use LabReflist\Support\Text;

/**
 * Pure logic, no WordPress or network calls.
 *
 * Rules: "always exclude" beats everything. "Always include" records skip the publication-type filter
 * and are never removed by the cap. De-duplication: same DOI (case-insensitive), and, when published
 * preprints are hidden, a preprint whose title and year (±1) match a journal article.
 */
final class Pipeline {

	/** Titles shorter than this are too generic ("Correction", "Editorial") to match on. */
	private const MIN_TITLE_MATCH = 20;

	/**
	 * Runs the pipeline.
	 *
	 * @param array<Record> $found    Records from the search.
	 * @param array<Record> $included Records fetched for "always include".
	 * @param ListSettings  $settings List settings.
	 */
	public static function process( array $found, array $included, ListSettings $settings ): PipelineResult {
		$stats = array(
			'found'          => count( $found ),
			'included'       => 0,
			'excluded_ids'   => 0,
			'excluded_types' => 0,
			'duplicates'     => 0,
			'capped'         => 0,
		);

		// 1. Merge.
		$records       = array();
		$included_uids = array();
		foreach ( $found as $record ) {
			$records[ $record->uid ] = $record;
		}
		foreach ( $included as $record ) {
			$included_uids[ $record->uid ] = true;
			if ( ! isset( $records[ $record->uid ] ) ) {
				$records[ $record->uid ] = $record;
				++$stats['included'];
			}
		}

		// 2. Always exclude.
		$exclude = $settings->exclude_ids();
		foreach ( $records as $uid => $record ) {
			foreach ( $exclude as $id ) {
				if ( $id->matches( $record ) ) {
					unset( $records[ $uid ] );
					++$stats['excluded_ids'];
					continue 2;
				}
			}
		}

		// 3. Publication types.
		$type_names = $settings->excluded_type_names();
		foreach ( $records as $uid => $record ) {
			if ( ! isset( $included_uids[ $uid ] ) && '' !== PubTypes::excluded_type( $record, $type_names ) ) {
				unset( $records[ $uid ] );
				++$stats['excluded_types'];
			}
		}

		// 4. De-duplicate.
		$before  = count( $records );
		$records = self::dedupe( array_values( $records ), (bool) $settings->get( 'hide_published_preprints' ), $included_uids );

		$stats['duplicates'] = $before - count( $records );

		// 5. Sort.
		$records = self::sort( $records, (string) $settings->get( 'sort' ) );

		// 6. Cap, never dropping "always include" records.
		$excess = count( $records ) - (int) $settings->get( 'max_results' );
		for ( $i = count( $records ) - 1; $i >= 0 && $excess > 0; $i-- ) {
			if ( ! isset( $included_uids[ $records[ $i ]->uid ] ) ) {
				array_splice( $records, $i, 1 );
				++$stats['capped'];
				--$excess;
			}
		}

		return new PipelineResult( $records, $stats );
	}

	/**
	 * Removes duplicates, keeping the better record of each pair.
	 *
	 * @param array<Record>       $records         Records.
	 * @param bool                $match_preprints Whether to drop preprints that match a journal article by title.
	 * @param array<string, true> $included_uids   "Always include" uids (preferred when duplicated).
	 * @return array<Record>
	 */
	public static function dedupe( array $records, bool $match_preprints, array $included_uids = array() ): array {
		$kept   = array();
		$by_doi = array();
		foreach ( $records as $record ) {
			$doi = $record->doi_key();
			if ( '' !== $doi && isset( $by_doi[ $doi ] ) ) {
				$index = $by_doi[ $doi ];
				if ( self::better( $record, $kept[ $index ], $included_uids ) ) {
					$kept[ $index ] = $record;
				}
				continue;
			}
			$kept[] = $record;
			if ( '' !== $doi ) {
				$by_doi[ $doi ] = count( $kept ) - 1;
			}
		}

		if ( ! $match_preprints ) {
			return $kept;
		}

		$articles = array();
		foreach ( $kept as $record ) {
			$key = self::title_key( $record );
			if ( ! $record->is_preprint && '' !== $key ) {
				$articles[ $key ][] = (int) $record->year;
			}
		}
		return array_values(
			array_filter(
				$kept,
				static function ( Record $r ) use ( $articles, $included_uids ): bool {
					if ( ! $r->is_preprint || isset( $included_uids[ $r->uid ] ) ) {
						return true;
					}
					foreach ( $articles[ self::title_key( $r ) ] ?? array() as $year ) {
						if ( null === $r->year || 0 === $year || abs( $year - $r->year ) <= 1 ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	}

	/**
	 * Sorts records. "added" uses the date added to the database.
	 *
	 * Newest/oldest sort by the year shown in the citation first, then by the first publication date.
	 * The two can differ: a paper published online in December 2025 may appear in a 2026 issue, and
	 * sorting by date alone would put it among the 2025 papers while it reads "2026".
	 *
	 * @param array<Record> $records Records.
	 * @param string        $sort    SearchOptions::SORT_*.
	 * @return array<Record>
	 */
	public static function sort( array $records, string $sort ): array {
		$key = static function ( Record $r ) use ( $sort ): string {
			$year = $r->year ?? (int) substr( $r->pub_date, 0, 4 );
			if ( SearchOptions::SORT_ADDED === $sort ) {
				$date = '' !== $r->added_date ? $r->added_date : $r->pub_date;
				return '' !== $date ? $date : sprintf( '%04d-00-00', $year );
			}
			return sprintf( '%04d|%s', $year, $r->pub_date );
		};
		usort(
			$records,
			static function ( Record $a, Record $b ) use ( $key, $sort ): int {
				$cmp = strcmp( $key( $a ), $key( $b ) );
				return SearchOptions::SORT_OLDEST === $sort ? $cmp : -$cmp;
			}
		);
		return $records;
	}

	/**
	 * Whether $candidate should replace $current as the copy to keep.
	 *
	 * @param Record              $candidate     New record.
	 * @param Record              $current       Kept record.
	 * @param array<string, true> $included_uids "Always include" uids.
	 */
	private static function better( Record $candidate, Record $current, array $included_uids ): bool {
		$score = static fn( Record $r ): int => ( isset( $included_uids[ $r->uid ] ) ? 4 : 0 )
			+ ( $r->is_preprint ? 0 : 2 )
			+ ( 'MED' === $r->source_db ? 1 : 0 );
		return $score( $candidate ) > $score( $current );
	}

	/**
	 * Normalised title for matching: folded, letters and digits only; "" if too short.
	 *
	 * @param Record $record Record.
	 */
	private static function title_key( Record $record ): string {
		$key = (string) preg_replace( '/[^a-z0-9]+/', '', Text::fold( wp_strip_all_tags( $record->title ) ) );
		return strlen( $key ) >= self::MIN_TITLE_MATCH ? $key : '';
	}

	/**
	 * The identifier to offer for an "Exclude" action on this record.
	 *
	 * @param Record $record Record.
	 */
	public static function exclude_line( Record $record ): string {
		$id = Identifier::for_record( $record );
		return null === $id ? '' : $id->to_line();
	}
}
