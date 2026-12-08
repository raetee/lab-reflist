<?php
/**
 * NCBI PubMed E-utilities adapter: esearch for ids, then esummary (JSON) in batches.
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
 * See docs/phase0-plan.md §1.2 and decision D1.
 */
final class PubMedSource implements SourceInterface {

	public const ESEARCH_URL  = 'https://eutils.ncbi.nlm.nih.gov/entrez/eutils/esearch.fcgi';
	public const ESUMMARY_URL = 'https://eutils.ncbi.nlm.nih.gov/entrez/eutils/esummary.fcgi';
	public const WEB_URL      = 'https://pubmed.ncbi.nlm.nih.gov/?term=';
	public const TOOL         = 'lab-reflist';

	/** PubMed esearch cannot return more than 9,999 ids. */
	public const MAX_IDS = 9999;

	private const SUMMARY_BATCH = 200;

	/**
	 * Waits between requests.
	 *
	 * @var callable(float): void
	 */
	private $sleeper;

	/**
	 * Time of the previous request, for throttling.
	 *
	 * @var float
	 */
	private float $last_request = 0.0;

	/**
	 * Constructor.
	 *
	 * @param ClientInterface $client  HTTP client.
	 * @param string          $email   Contact email (NCBI asks for tool + email).
	 * @param string          $api_key Optional NCBI API key.
	 * @param callable|null   $sleeper Receives seconds to wait; injectable for tests.
	 */
	public function __construct(
		private readonly ClientInterface $client,
		private readonly string $email = '',
		private readonly string $api_key = '',
		?callable $sleeper = null,
	) {
		$this->sleeper = $sleeper ?? static function ( float $seconds ): void {
			usleep( (int) round( $seconds * 1_000_000 ) );
		};
	}

	/**
	 * Machine id stored with each list.
	 */
	public function id(): string {
		return 'pubmed';
	}

	/**
	 * Human-readable name.
	 */
	public function label(): string {
		return 'PubMed';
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
			$query .= sprintf( ' AND %d:%d[dp]', $range[0], $range[1] );
		}
		if ( ! $options->include_preprints ) {
			$query .= ' NOT preprint[pt]';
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
		$query  = $this->build_query( $user_query, $options );
		$retmax = min( self::MAX_IDS, max( 1, $options->max_results ) );
		// "Date added" is PubMed's default order ("most recent"); otherwise sort by publication date.
		$sort = SearchOptions::SORT_ADDED === $options->sort ? '' : 'pub_date';

		[ $pmids, $total, $warnings, $unreliable ] = $this->esearch( $query, $retmax, $sort );

		// esearch can only sort newest first. For "oldest first", fetch the last $retmax ids instead.
		if ( SearchOptions::SORT_OLDEST === $options->sort && $total > $retmax ) {
			$retstart  = min( $total - $retmax, self::MAX_IDS - 1 );
			[ $pmids ] = $this->esearch( $query, $retmax, $sort, $retstart );
		}

		[ $records, $summary_warnings ] = $this->esummary( $pmids );

		if ( $options->include_preprints && $options->hide_published_preprints ) {
			$records = array_filter( $records, static fn( Record $r ): bool => ! $r->is_preprint || '' === $r->published_version_uid );
		}
		$records = array_values( $records );
		if ( SearchOptions::SORT_OLDEST === $options->sort ) {
			$records = array_reverse( $records );
		}

		return new SearchResult( $records, $total, $query, array_merge( $warnings, $summary_warnings ), $unreliable );
	}

	/**
	 * Fetches specific records ("always include").
	 *
	 * @param array<Identifier> $ids Identifiers.
	 * @throws \LabReflist\Http\HttpError On network failure.
	 * @throws SourceError On an API error or malformed response.
	 */
	public function fetch_by_ids( array $ids ): SearchResult {
		$pmids    = array();
		$terms    = array();
		$warnings = array();
		foreach ( $ids as $id ) {
			switch ( $id->type ) {
				case Identifier::PMID:
					$pmids[] = $id->value;
					break;
				case Identifier::DOI:
					$terms[] = '"' . str_replace( '"', '', $id->value ) . '"[doi]';
					break;
				case Identifier::PMCID:
					$terms[] = $id->value . '[pmcid]';
					break;
				default:
					/* translators: %s: a Europe PMC preprint id such as PPR123456. */
					$warnings[] = sprintf( __( '%s is a Europe PMC preprint id and cannot be looked up in PubMed.', 'lab-reflist' ), $id->value );
			}
		}

		$query = implode( ' OR ', $terms );
		if ( array() !== $terms ) {
			[ $found ] = $this->esearch( $query, self::MAX_IDS );
			$pmids     = array_merge( $pmids, $found );
		}

		[ $records, $summary_warnings ] = $this->esummary( array_values( array_unique( $pmids ) ) );
		$keyed                          = array();
		foreach ( $records as $record ) {
			$keyed[ $record->uid ] = $record;
		}

		$lookup_ids = array_filter( $ids, static fn( Identifier $id ): bool => Identifier::PPR !== $id->type );
		return new SearchResult(
			array_values( $keyed ),
			count( $keyed ),
			$query,
			array_merge( $warnings, $summary_warnings, EuropePmcSource::not_found_warnings( $lookup_ids, $keyed ) )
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
	 * Runs esearch.
	 *
	 * @param string $term     Full query.
	 * @param int    $retmax   Maximum ids.
	 * @param string $sort     "pub_date", or "" for PubMed's default (most recently added first).
	 * @param int    $retstart Offset of the first id.
	 * @return array{0: array<string>, 1: int, 2: array<string>, 3: bool} PMIDs (newest first), total count,
	 *                                                            warnings, and whether terms were ignored.
	 * @throws SourceError On an API error or malformed response.
	 */
	private function esearch( string $term, int $retmax, string $sort = 'pub_date', int $retstart = 0 ): array {
		$fields = array(
			'db'      => 'pubmed',
			'term'    => $term,
			'retmax'  => $retmax,
			'retmode' => 'json',
		);
		if ( '' !== $sort ) {
			$fields['sort'] = $sort;
		}
		if ( $retstart > 0 ) {
			$fields['retstart'] = $retstart;
		}
		$data = $this->request( self::ESEARCH_URL, $fields );

		$result = $data['esearchresult'] ?? null;
		if ( ! is_array( $result ) ) {
			SourceError::throw_incomplete( $this->label() );
		}
		if ( isset( $result['ERROR'] ) && is_scalar( $result['ERROR'] ) ) {
			SourceError::throw_reported( $this->label(), (string) $result['ERROR'] );
		}
		if ( ! isset( $result['count'], $result['idlist'] ) || ! is_array( $result['idlist'] ) ) {
			SourceError::throw_incomplete( $this->label() );
		}

		return array(
			array_values( array_map( 'strval', array_filter( $result['idlist'], 'is_scalar' ) ) ),
			(int) $result['count'],
			self::search_warnings( $result ),
			array() !== self::terms_not_found( $result ),
		);
	}

	/**
	 * Terms PubMed could not find and silently left out of the search.
	 *
	 * @param array<string, mixed> $result esearchresult object.
	 * @return array<string>
	 */
	public static function terms_not_found( array $result ): array {
		$not_found = array();
		foreach ( array( 'errorlist', 'warninglist' ) as $list_key ) {
			foreach ( array( 'phrasesnotfound', 'quotedphrasesnotfound' ) as $key ) {
				$items = $result[ $list_key ][ $key ] ?? array();
				if ( is_array( $items ) ) {
					$not_found = array_merge( $not_found, array_filter( $items, 'is_string' ) );
				}
			}
		}
		return array_values( array_unique( array_filter( array_map( 'trim', $not_found ) ) ) );
	}

	/**
	 * Turns esearch errorlist/warninglist into editor-facing warnings. PubMed silently drops terms it
	 * cannot find and searches the rest, which can produce a completely different list.
	 *
	 * @param array<string, mixed> $result esearchresult object.
	 * @return array<string>
	 */
	public static function search_warnings( array $result ): array {
		$warnings  = array();
		$not_found = self::terms_not_found( $result );
		if ( array() !== $not_found ) {
			$warnings[] = sprintf(
				/* translators: %s: comma-separated search terms. */
				__( 'PubMed could not find these terms and ignored them, so results may not match your intent: %s', 'lab-reflist' ),
				implode( ', ', $not_found )
			);
		}
		$messages = $result['warninglist']['outputmessages'] ?? array();
		if ( is_array( $messages ) ) {
			foreach ( array_filter( $messages, 'is_string' ) as $message ) {
				/* translators: %s: a message from PubMed. */
				$warnings[] = sprintf( __( 'PubMed: %s', 'lab-reflist' ), $message );
			}
		}
		return $warnings;
	}

	/**
	 * Runs esummary in batches.
	 *
	 * @param array<string> $pmids PMIDs in the desired order.
	 * @return array{0: array<Record>, 1: array<string>} Records in the same order, and warnings.
	 * @throws SourceError On a malformed response.
	 */
	private function esummary( array $pmids ): array {
		$records  = array();
		$warnings = array();
		foreach ( array_chunk( $pmids, self::SUMMARY_BATCH ) as $batch ) {
			$data   = $this->request(
				self::ESUMMARY_URL,
				array(
					'db'      => 'pubmed',
					'id'      => implode( ',', $batch ),
					'retmode' => 'json',
					'version' => '2.0',
				)
			);
			$result = $data['result'] ?? null;
			if ( ! is_array( $result ) || ! isset( $result['uids'] ) || ! is_array( $result['uids'] ) ) {
				SourceError::throw_incomplete( $this->label() );
			}
			foreach ( $batch as $pmid ) {
				$raw    = $result[ $pmid ] ?? null;
				$record = is_array( $raw ) ? PubMedNormaliser::normalise( $raw ) : null;
				if ( null === $record ) {
					/* translators: %s: a PubMed id. */
					$warnings[] = sprintf( __( 'PubMed returned no summary for PMID %s.', 'lab-reflist' ), $pmid );
					continue;
				}
				$records[] = $record;
			}
		}
		return array( $records, $warnings );
	}

	/**
	 * Throttled POST with tool/email/api_key added; returns decoded JSON.
	 *
	 * @param string                               $url    Endpoint.
	 * @param array<string, string|int|float|bool> $fields Form fields.
	 * @return array<string, mixed>
	 * @throws SourceError When the response is not JSON.
	 */
	private function request( string $url, array $fields ): array {
		$fields['tool'] = self::TOOL;
		if ( '' !== $this->email ) {
			$fields['email'] = $this->email;
		}
		if ( '' !== $this->api_key ) {
			$fields['api_key'] = $this->api_key;
		}

		// NCBI allows 3 requests/second without a key, 10 with one. Leave a small margin.
		$interval = '' !== $this->api_key ? 0.11 : 0.34;
		$wait     = $this->last_request + $interval - microtime( true );
		if ( $this->last_request > 0 && $wait > 0 ) {
			( $this->sleeper )( $wait );
		}
		$this->last_request = microtime( true );

		return SourceError::decode_json( $this->client->post_form( $url, $fields ), $this->label() );
	}
}
