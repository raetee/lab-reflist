<?php
/**
 * Contract for a literature data source. Add a new source (e.g. OpenAlex) by implementing this;
 * rendering and caching only ever see normalised Record objects.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Sources;

use LabReflist\Model\Identifier;
use LabReflist\Model\SearchOptions;
use LabReflist\Model\SearchResult;

/**
 * Data source adapter.
 */
interface SourceInterface {

	/**
	 * Machine id stored with each list, e.g. "europepmc".
	 */
	public function id(): string;

	/**
	 * Human-readable name, e.g. "Europe PMC".
	 */
	public function label(): string;

	/**
	 * The full query the source will receive: the user's query plus year and preprint clauses.
	 *
	 * @param string        $user_query Query exactly as the editor typed it.
	 * @param SearchOptions $options    Options.
	 */
	public function build_query( string $user_query, SearchOptions $options ): string;

	/**
	 * Runs a search and returns normalised records, honouring every option (years, preprints, sort, max).
	 *
	 * @param string        $user_query Query exactly as the editor typed it.
	 * @param SearchOptions $options    Options.
	 * @throws \LabReflist\Http\HttpError On network failure.
	 * @throws SourceError On an API error or malformed response.
	 */
	public function search( string $user_query, SearchOptions $options ): SearchResult;

	/**
	 * Fetches specific records ("always include").
	 *
	 * @param array<Identifier> $ids Identifiers.
	 * @throws \LabReflist\Http\HttpError On network failure.
	 * @throws SourceError On an API error or malformed response.
	 */
	public function fetch_by_ids( array $ids ): SearchResult;

	/**
	 * Link that opens the same search on the database's own website.
	 *
	 * @param string $full_query Output of build_query().
	 */
	public function build_web_search_url( string $full_query ): string;
}
