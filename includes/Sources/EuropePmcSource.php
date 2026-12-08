<?php
/**
 * Europe PMC REST API adapter (the default source).
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Sources;

use LabReflist\Http\ClientInterface;
use LabReflist\Model\Identifier;
use LabReflist\Model\Record;
use LabReflist\Model\SearchOptions;
use LabReflist\Model\SearchResult;

/**
 * Uses POST /searchPOST (GET refuses queries over 1,500 characters) with resultType=lite and cursorMark paging.
 * See docs/phase0-plan.md §1.1 and decisions D1–D2.
 */
final class EuropePmcSource implements SourceInterface {

	public const SEARCH_URL = 'https://www.ebi.ac.uk/europepmc/webservices/rest/searchPOST';
	public const WEB_URL    = 'https://europepmc.org/search?query=';
	public const MAX_PAGE   = 1000;

	/** Identifiers per lookup query, to keep each query a reasonable size. */
	private const ID_BATCH = 100;

	/**
	 * Constructor.
	 *
	 * @param ClientInterface $client HTTP client.
	 */
	public function __construct( private readonly ClientInterface $client ) {}

	/**
	 * Machine id stored with each list.
	 */
	public function id(): string {
		return 'europepmc';
	}

	/**
	 * Human-readable name.
	 */
	public function label(): string {
		return 'Europe PMC';
	}

	/**
	 * The full query the source will receive: the user query plus year and preprint clauses.
	 *
	 * @param string        $user_query Query exactly as the editor typed it.
	 * @param SearchOptions $options    Options.
	 */
	public function build_query( string $user_query, SearchOptions $options ): string {
		$query = '(' . trim( $user_query ) . ')';
		$range = $options->year_range();
		if ( null !== $range ) {
			$query .= sprintf( ' AND PUB_YEAR:[%d TO %d]', $range[0], $range[1] );
		}
		if ( ! $options->include_preprints ) {
			$query .= ' AND NOT SRC:PPR';
		} elseif ( $options->hide_published_preprints ) {
			$query .= ' AND NOT (SRC:PPR AND HAS_PUBLISHED_VERSION:Y)';
		}
		return $query;
	}

	/**
	 * Runs a search and returns normalised records, honouring every option.
	 *
	 * @param string        $user_query Query exactly as the editor typed it.
	 * @param SearchOptions $options    Options.
	 * @throws \LabReflist\Http\HttpError On network failure.
	 * @throws SourceError On an API error or malformed response.
	 */
	public function search( string $user_query, SearchOptions $options ): SearchResult {
		$query = $this->build_query( $user_query, $options );
		$sort  = match ( $options->sort ) {
			SearchOptions::SORT_OLDEST => 'P_PDATE_D asc',
			SearchOptions::SORT_ADDED  => 'FIRST_IDATE_D desc',
			default                    => 'P_PDATE_D desc',
		};
		$max   = max( 1, $options->max_results );

		[ $records, $total ] = $this->fetch_all( $query, 'lite', $sort, $max );

		// Preprints that are shown although a published version exists: find the link (core only, usually few).
		if ( $options->include_preprints && ! $options->hide_published_preprints ) {
			$records = $this->add_published_links( $query, $records );
		}

		return new SearchResult( array_values( $records ), $total, $query );
	}

	/**
	 * Fetches specific records ("always include").
	 *
	 * @param array<Identifier> $ids Identifiers.
	 * @throws \LabReflist\Http\HttpError On network failure.
	 * @throws SourceError On an API error or malformed response.
	 */
	public function fetch_by_ids( array $ids ): SearchResult {
		$records = array();
		$queries = array();
		foreach ( array_chunk( $ids, self::ID_BATCH ) as $batch ) {
			$clauses = array();
			foreach ( $batch as $id ) {
				$clause = self::id_clause( $id );
				if ( '' !== $clause ) {
					$clauses[] = $clause;
				}
			}
			if ( array() === $clauses ) {
				continue;
			}
			$query     = implode( ' OR ', $clauses );
			$queries[] = $query;
			[ $found ] = $this->fetch_all( $query, 'lite', 'P_PDATE_D desc', self::MAX_PAGE );
			$records  += $found;
		}

		return new SearchResult(
			array_values( $records ),
			count( $records ),
			implode( ' OR ', $queries ),
			self::not_found_warnings( $ids, $records )
		);
	}

	/**
	 * Link that opens the same search on the database website.
	 *
	 * @param string $full_query Output of build_query().
	 */
	public function build_web_search_url( string $full_query ): string {
		return self::WEB_URL . rawurlencode( $full_query );
	}

	/**
	 * Query clause for one identifier.
	 *
	 * @param Identifier $id Identifier.
	 */
	public static function id_clause( Identifier $id ): string {
		return match ( $id->type ) {
			Identifier::PMID  => '(EXT_ID:' . $id->value . ' AND SRC:MED)',
			Identifier::PMCID => 'PMCID:' . $id->value,
			Identifier::DOI   => 'DOI:"' . str_replace( '"', '', $id->value ) . '"',
			Identifier::PPR   => '(EXT_ID:' . $id->value . ' AND SRC:PPR)',
			default           => '',
		};
	}

	/**
	 * Warnings for identifiers that matched no record.
	 *
	 * @param array<Identifier>     $ids     Requested ids.
	 * @param array<string, Record> $records Found records.
	 * @return array<string>
	 */
	public static function not_found_warnings( array $ids, array $records ): array {
		$warnings = array();
		foreach ( $ids as $id ) {
			foreach ( $records as $record ) {
				if ( $id->matches( $record ) ) {
					continue 2;
				}
			}
			/* translators: %s: an identifier such as a PMID or DOI. */
			$warnings[] = sprintf( __( 'No record found for %s.', 'lab-reflist' ), $id->value );
		}
		return $warnings;
	}

	/**
	 * Pages through all results with cursorMark until $max records or the end.
	 *
	 * @param string $query       Full query.
	 * @param string $result_type lite or core.
	 * @param string $sort        Sort parameter.
	 * @param int    $max         Maximum records.
	 * @return array{0: array<string, Record>, 1: int} Records keyed by uid, and the total hit count.
	 * @throws SourceError On an API error or malformed response.
	 */
	private function fetch_all( string $query, string $result_type, string $sort, int $max ): array {
		$records = array();
		$total   = 0;
		$cursor  = '*';
		$fetched = 0;

		while ( $fetched < $max ) {
			$data = SourceError::decode_json(
				$this->client->post_form(
					self::SEARCH_URL,
					array(
						'query'      => $query,
						'format'     => 'json',
						'resultType' => $result_type,
						'pageSize'   => min( self::MAX_PAGE, $max - $fetched ),
						'cursorMark' => $cursor,
						'sort'       => $sort,
						'synonym'    => 'false',
					)
				),
				$this->label()
			);

			if ( isset( $data['errMsg'] ) && is_scalar( $data['errMsg'] ) ) {
				SourceError::throw_reported( $this->label(), (string) $data['errMsg'] );
			}
			$page = $data['resultList']['result'] ?? null;
			if ( ! is_array( $page ) || ! isset( $data['hitCount'] ) ) {
				SourceError::throw_incomplete( $this->label() );
			}

			$total = (int) $data['hitCount'];
			foreach ( $page as $raw ) {
				$record = is_array( $raw ) ? EuropePmcNormaliser::normalise( $raw ) : null;
				if ( null !== $record ) {
					$records[ $record->uid ] = $record;
				}
			}
			$fetched = count( $records );

			$next = isset( $data['nextCursorMark'] ) && is_string( $data['nextCursorMark'] ) ? $data['nextCursorMark'] : '';
			if ( array() === $page || '' === $next || $next === $cursor ) {
				break;
			}
			$cursor = $next;
		}

		return array( array_slice( $records, 0, $max, true ), $total );
	}

	/**
	 * Adds published_version_uid to preprints that have a published version.
	 *
	 * @param string                $query   Full query used for the main search.
	 * @param array<string, Record> $records Records keyed by uid.
	 * @return array<string, Record>
	 * @throws SourceError On an API error or malformed response.
	 */
	private function add_published_links( string $query, array $records ): array {
		$has_preprints = array_filter( $records, static fn( Record $r ): bool => $r->is_preprint );
		if ( array() === $has_preprints ) {
			return $records;
		}
		[ $linked ] = $this->fetch_all( $query . ' AND SRC:PPR AND HAS_PUBLISHED_VERSION:Y', 'core', 'P_PDATE_D desc', self::MAX_PAGE );
		foreach ( $linked as $uid => $core_record ) {
			if ( isset( $records[ $uid ] ) && '' !== $core_record->published_version_uid ) {
				$records[ $uid ] = $records[ $uid ]->with( array( 'published_version_uid' => $core_record->published_version_uid ) );
			}
		}
		return $records;
	}
}
