<?php
/**
 * Output of Fetcher::run().
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Refresh;

use LabReflist\Model\Record;

/**
 * Value object.
 */
final class FetchOutcome {

	/**
	 * Constructor.
	 *
	 * @param array<Record>      $records    Final records.
	 * @param int                $total_hits Hits reported by the source.
	 * @param string             $query_sent Full query sent.
	 * @param string             $web_url    The same search on the database website.
	 * @param array<string>      $warnings   Warnings for editors.
	 * @param array<string, int> $stats      Pipeline counts.
	 * @param bool               $unreliable See SearchResult::$unreliable.
	 */
	public function __construct(
		public readonly array $records,
		public readonly int $total_hits,
		public readonly string $query_sent,
		public readonly string $web_url,
		public readonly array $warnings,
		public readonly array $stats,
		public readonly bool $unreliable = false,
	) {}
}
