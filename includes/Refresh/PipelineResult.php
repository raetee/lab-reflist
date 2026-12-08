<?php
/**
 * Output of Pipeline::process().
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Refresh;

use LabReflist\Model\Record;

/**
 * Value object.
 */
final class PipelineResult {

	/**
	 * Constructor.
	 *
	 * @param array<Record>      $records Final records, sorted and capped.
	 * @param array<string, int> $stats   Counts: found, included, excluded_ids, excluded_types, duplicates, capped.
	 */
	public function __construct(
		public readonly array $records,
		public readonly array $stats,
	) {}
}
