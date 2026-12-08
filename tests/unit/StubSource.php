<?php
/**
 * Source double that returns a preset result (or throws a preset error) and counts searches.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Tests;

use LabReflist\Model\SearchOptions;
use LabReflist\Model\SearchResult;
use LabReflist\Sources\SourceInterface;

final class StubSource implements SourceInterface {

	public int $searches = 0;

	public function __construct( private SearchResult|\Throwable $answer, private string $source_id = 'europepmc' ) {}

	public function id(): string {
		return $this->source_id;
	}

	public function label(): string {
		return 'Stub';
	}

	public function build_query( string $user_query, SearchOptions $options ): string {
		return $user_query;
	}

	public function search( string $user_query, SearchOptions $options ): SearchResult {
		++$this->searches;
		if ( $this->answer instanceof \Throwable ) {
			throw $this->answer;
		}
		return $this->answer;
	}

	public function fetch_by_ids( array $ids ): SearchResult {
		return new SearchResult();
	}

	public function build_web_search_url( string $full_query ): string {
		return 'https://example.org/search?q=' . rawurlencode( $full_query );
	}
}
