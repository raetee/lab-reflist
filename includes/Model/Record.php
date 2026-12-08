<?php
/**
 * One normalised reference, the same shape whichever source it came from.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Model;

/**
 * Immutable value object. Missing text fields are empty strings, never null,
 * so templates never need null checks.
 */
final class Record {

	/**
	 * Constructor. Use named arguments.
	 *
	 * @param string        $uid                   Source-qualified id, e.g. "MED:12345678" or "PPR:PPR123456".
	 * @param string        $source_db             Europe PMC source code: MED, PMC, PPR, AGR, … (PubMed records use MED).
	 * @param string        $pmid                  PubMed id.
	 * @param string        $pmcid                 PubMed Central id, e.g. "PMC1234567".
	 * @param string        $doi                   DOI as the source gave it (case preserved).
	 * @param string        $title                 Title; entities decoded; may contain inline HTML (sanitised at render time).
	 * @param array<string> $authors               Display names in "Surname Initials" form, in order.
	 * @param string        $journal_abbrev        NLM journal abbreviation.
	 * @param string        $journal_full          Full journal name, if the source gives it.
	 * @param int|null      $year                  Publication year shown in the citation.
	 * @param string        $volume                Volume.
	 * @param string        $issue                 Issue.
	 * @param string        $pages                 Page range or article number.
	 * @param string        $pub_date              ISO date (YYYY-MM-DD) of first publication, used for sorting; may be "".
	 * @param string        $added_date            ISO date the record was added to the database (for "date added" sorting).
	 * @param array<string> $pub_types             Publication types, lower case, in the source's vocabulary.
	 * @param bool          $is_preprint           True for preprints.
	 * @param string        $preprint_server       e.g. "bioRxiv".
	 * @param string        $published_version_uid uid of the published version of a preprint, if known.
	 * @param bool|null     $is_open_access        Null when the source does not say.
	 * @param int|null      $cited_by_count        Null when the source does not say.
	 */
	public function __construct(
		public readonly string $uid,
		public readonly string $source_db = '',
		public readonly string $pmid = '',
		public readonly string $pmcid = '',
		public readonly string $doi = '',
		public readonly string $title = '',
		public readonly array $authors = array(),
		public readonly string $journal_abbrev = '',
		public readonly string $journal_full = '',
		public readonly ?int $year = null,
		public readonly string $volume = '',
		public readonly string $issue = '',
		public readonly string $pages = '',
		public readonly string $pub_date = '',
		public readonly string $added_date = '',
		public readonly array $pub_types = array(),
		public readonly bool $is_preprint = false,
		public readonly string $preprint_server = '',
		public readonly string $published_version_uid = '',
		public readonly ?bool $is_open_access = null,
		public readonly ?int $cited_by_count = null,
	) {}

	/**
	 * Authors joined as one string, e.g. "Smith J, Jones AB".
	 */
	public function author_string(): string {
		return implode( ', ', $this->authors );
	}

	/**
	 * DOI in lower case, for matching and de-duplication (DOIs are case-insensitive).
	 */
	public function doi_key(): string {
		return strtolower( $this->doi );
	}

	/**
	 * Links for this record. Every record gets a Europe PMC link; PubMed and DOI links when the ids exist.
	 *
	 * @return array{doi?: string, europepmc?: string, pubmed?: string}
	 */
	public function urls(): array {
		$urls = array();
		if ( '' !== $this->doi ) {
			$urls['doi'] = 'https://doi.org/' . $this->doi;
		}
		$europepmc = self::europepmc_url( $this->uid );
		if ( '' !== $europepmc ) {
			$urls['europepmc'] = $europepmc;
		}
		if ( '' !== $this->pmid ) {
			$urls['pubmed'] = 'https://pubmed.ncbi.nlm.nih.gov/' . rawurlencode( $this->pmid ) . '/';
		}
		return $urls;
	}

	/**
	 * Europe PMC article page for a uid such as "MED:12345678" or "PPR:PPR123456"; "" if malformed.
	 *
	 * @param string $uid Source-qualified id.
	 */
	public static function europepmc_url( string $uid ): string {
		$parts = explode( ':', $uid, 2 );
		if ( 2 !== count( $parts ) || '' === $parts[0] || '' === $parts[1] ) {
			return '';
		}
		return 'https://europepmc.org/article/' . rawurlencode( $parts[0] ) . '/' . rawurlencode( $parts[1] );
	}

	/**
	 * A copy with some fields changed.
	 *
	 * @param array<string, mixed> $changes Field name => new value.
	 */
	public function with( array $changes ): self {
		return self::from_array( array_merge( $this->to_array(), $changes ) );
	}

	/**
	 * Plain array for storage (JSON-encoded in post meta).
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return get_object_vars( $this );
	}

	/**
	 * Rebuilds a record from to_array() output. Unknown keys are ignored and wrong types are coerced,
	 * so stored data from an older plugin version still loads.
	 *
	 * @param array<string, mixed> $data Stored data.
	 */
	public static function from_array( array $data ): self {
		$str  = static fn( string $key ): string => isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : '';
		$list = static fn( string $key ): array => isset( $data[ $key ] ) && is_array( $data[ $key ] )
			? array_values( array_map( 'strval', array_filter( $data[ $key ], 'is_scalar' ) ) )
			: array();
		$int  = static fn( string $key ): ?int => isset( $data[ $key ] ) && is_numeric( $data[ $key ] ) ? (int) $data[ $key ] : null;
		$bool = static fn( string $key ): ?bool => isset( $data[ $key ] ) && is_bool( $data[ $key ] ) ? $data[ $key ] : null;

		return new self(
			uid: $str( 'uid' ),
			source_db: $str( 'source_db' ),
			pmid: $str( 'pmid' ),
			pmcid: $str( 'pmcid' ),
			doi: $str( 'doi' ),
			title: $str( 'title' ),
			authors: $list( 'authors' ),
			journal_abbrev: $str( 'journal_abbrev' ),
			journal_full: $str( 'journal_full' ),
			year: $int( 'year' ),
			volume: $str( 'volume' ),
			issue: $str( 'issue' ),
			pages: $str( 'pages' ),
			pub_date: $str( 'pub_date' ),
			added_date: $str( 'added_date' ),
			pub_types: $list( 'pub_types' ),
			is_preprint: true === ( $data['is_preprint'] ?? false ),
			preprint_server: $str( 'preprint_server' ),
			published_version_uid: $str( 'published_version_uid' ),
			is_open_access: $bool( 'is_open_access' ),
			cited_by_count: $int( 'cited_by_count' ),
		);
	}
}
