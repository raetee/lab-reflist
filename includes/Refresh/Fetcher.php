<?php
/**
 * Runs a list's search end to end (search, include lookups, pipeline) without saving anything.
 * Used by the preview now and by refreshes in Phase 3.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Refresh;

use LabReflist\Model\ListSettings;
use LabReflist\Sources\SourceInterface;

/**
 * Stateless.
 */
final class Fetcher {

	/**
	 * Fetches and processes.
	 *
	 * @param ListSettings    $settings Settings.
	 * @param SourceInterface $source   Source chosen for the list.
	 * @throws \LabReflist\Http\HttpError On network failure.
	 * @throws \LabReflist\Sources\SourceError On an API error or malformed response.
	 */
	public static function run( ListSettings $settings, SourceInterface $source ): FetchOutcome {
		$main     = $source->search( (string) $settings->get( 'query' ), $settings->search_options() );
		$warnings = array_merge( $settings->warnings(), $main->warnings );

		$include_ids = $settings->include_ids();
		$included    = array();
		if ( array() !== $include_ids ) {
			$lookup   = $source->fetch_by_ids( $include_ids );
			$included = $lookup->records;
			$warnings = array_merge( $warnings, $lookup->warnings );
		}

		$result = Pipeline::process( $main->records, $included, $settings );

		return new FetchOutcome(
			$result->records,
			$main->total_hits,
			$main->query_sent,
			$source->build_web_search_url( $main->query_sent ),
			array_values( array_unique( $warnings ) ),
			$result->stats,
			$main->unreliable
		);
	}
}
