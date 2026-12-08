<?php
/**
 * What a source search or ID lookup returns.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Model;

/**
 * Value object.
 */
final class SearchResult {

	/**
	 * Constructor.
	 *
	 * @param array<Record> $records    Normalised records, in the order the source returned them.
	 * @param int           $total_hits Total matches reported by the source (may exceed count($records)).
	 * @param string        $query_sent The full query actually sent, after year/preprint clauses were added.
	 * @param array<string> $warnings   Non-fatal problems worth showing to an editor.
	 */
	public function __construct(
		public readonly array $records = array(),
		public readonly int $total_hits = 0,
		public readonly string $query_sent = '',
		public readonly array $warnings = array(),
	) {}
}
