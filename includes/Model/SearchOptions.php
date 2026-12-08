<?php
/**
 * Options that change what a source search returns.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Model;

/**
 * Value object passed to SourceInterface::search().
 */
final class SearchOptions {

	public const SORT_NEWEST = 'newest';
	public const SORT_OLDEST = 'oldest';
	public const SORT_ADDED  = 'added';
	public const SORTS       = array( self::SORT_NEWEST, self::SORT_OLDEST, self::SORT_ADDED );

	/** Earliest year sent when only "to" is given (sources need a closed range). */
	public const MIN_YEAR = 1800;

	/**
	 * Constructor.
	 *
	 * @param int|null $year_from                Earliest publication year, inclusive.
	 * @param int|null $year_to                  Latest publication year, inclusive.
	 * @param bool     $include_preprints        Whether preprints are wanted at all.
	 * @param bool     $hide_published_preprints Hide preprints that have a published version.
	 * @param int      $max_results              Stop after this many records.
	 * @param string   $sort                     SORT_NEWEST (publication date), SORT_OLDEST, or SORT_ADDED (date added to the database, newest first).
	 */
	public function __construct(
		public readonly ?int $year_from = null,
		public readonly ?int $year_to = null,
		public readonly bool $include_preprints = true,
		public readonly bool $hide_published_preprints = true,
		public readonly int $max_results = 500,
		public readonly string $sort = self::SORT_NEWEST,
	) {}

	/**
	 * Year range as a closed [from, to] pair, or null when no year filter applies.
	 * A missing end defaults to MIN_YEAR or next year (online-first papers can carry next year's date).
	 *
	 * @param int|null $current_year For tests; defaults to the current year.
	 * @return array{0: int, 1: int}|null
	 */
	public function year_range( ?int $current_year = null ): ?array {
		if ( null === $this->year_from && null === $this->year_to ) {
			return null;
		}
		$from = $this->year_from ?? self::MIN_YEAR;
		$to   = $this->year_to ?? ( ( $current_year ?? (int) gmdate( 'Y' ) ) + 1 );
		return $from <= $to ? array( $from, $to ) : array( $to, $from );
	}
}
