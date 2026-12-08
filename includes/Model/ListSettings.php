<?php
/**
 * The settings of one reference list: defaults, sanitising and convenient accessors.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Model;

use LabReflist\Support\PubTypes;

/**
 * Immutable. Stored as one array in post meta (META_KEY), which is revisioned with the list post.
 * The list's slug is the post's post_name, not part of these settings.
 */
final class ListSettings {

	public const META_KEY = '_labrl_list';
	public const SOURCES  = array( 'europepmc', 'pubmed' );
	public const LAYOUTS  = array( 'ol', 'ul', 'p' );
	public const REFRESH  = array( 'inherit', '6h', '12h', 'daily', 'weekly' );

	/** Longest query accepted, in characters. */
	public const MAX_QUERY = 10000;

	private const BOOLEANS = array(
		'include_preprints',
		'hide_published_preprints',
		'group_by_year',
		'link_doi',
		'link_europepmc',
		'link_pubmed',
		'new_tab',
		'show_oa',
		'show_citations',
		'search_link',
	);

	/**
	 * Sanitised values.
	 *
	 * @var array<string, mixed>
	 */
	private array $values;

	/**
	 * Use from_input() or from_stored().
	 *
	 * @param array<string, mixed> $values Sanitised values.
	 */
	private function __construct( array $values ) {
		$this->values = $values;
	}

	/**
	 * Display options that new lists inherit from the global settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function display_defaults(): array {
		return array(
			'authors_shown'  => 6,
			'layout'         => 'ol',
			'group_by_year'  => false,
			'initial_show'   => 0,
			'link_doi'       => true,
			'link_europepmc' => true,
			'link_pubmed'    => true,
			'new_tab'        => false,
			'show_oa'        => false,
			'show_citations' => false,
			'search_link'    => false,
		);
	}

	/**
	 * Defaults for a new list.
	 *
	 * @param array<string, mixed> $display Global display defaults (Options::all()['display']).
	 * @return array<string, mixed>
	 */
	public static function defaults( array $display = array() ): array {
		return array_merge(
			array(
				'notes'                    => '',
				'source'                   => 'europepmc',
				'query'                    => '',
				'year_from'                => null,
				'year_to'                  => null,
				'include_preprints'        => true,
				'hide_published_preprints' => true,
				'exclude_types'            => PubTypes::DEFAULT_EXCLUDED,
				'exclude_types_other'      => '',
				'max_results'              => 500,
				'sort'                     => SearchOptions::SORT_NEWEST,
				'exclude_ids'              => '',
				'include_ids'              => '',
				'highlight'                => '',
				'search_link_text'         => '',
				'refresh'                  => 'inherit',
			),
			self::sanitize_display( array_merge( self::display_defaults(), $display ) )
		);
	}

	/**
	 * From form or REST input, where an unticked checkbox is simply absent (= false).
	 *
	 * @param array<string, mixed> $input   Unslashed input.
	 * @param int                  $max_cap Maximum results allowed by the global settings.
	 */
	public static function from_input( array $input, int $max_cap ): self {
		foreach ( self::BOOLEANS as $key ) {
			$input[ $key ] = ! empty( $input[ $key ] );
		}
		return new self( self::sanitize( array_merge( self::defaults(), $input ), $max_cap ) );
	}

	/**
	 * From stored meta; missing keys take the defaults.
	 *
	 * @param mixed                $stored  Meta value.
	 * @param int                  $max_cap Maximum results allowed by the global settings.
	 * @param array<string, mixed> $display Global display defaults, for keys never saved.
	 */
	public static function from_stored( $stored, int $max_cap, array $display = array() ): self {
		$stored = is_array( $stored ) ? $stored : array();
		return new self( self::sanitize( array_merge( self::defaults( $display ), $stored ), $max_cap ) );
	}

	/**
	 * Sanitises display options (also used for the global display defaults).
	 *
	 * @param array<string, mixed> $in Input.
	 * @return array<string, mixed>
	 */
	public static function sanitize_display( array $in ): array {
		$d   = self::display_defaults();
		$out = array();
		foreach ( $d as $key => $default ) {
			$value = $in[ $key ] ?? $default;
			if ( is_bool( $default ) ) {
				$out[ $key ] = (bool) $value;
			}
		}
		$out['authors_shown'] = self::int_between( $in['authors_shown'] ?? $d['authors_shown'], 0, 100, 6 );
		$out['initial_show']  = self::int_between( $in['initial_show'] ?? $d['initial_show'], 0, 10000, 0 );
		$out['layout']        = in_array( $in['layout'] ?? '', self::LAYOUTS, true ) ? $in['layout'] : 'ol';
		return $out;
	}

	/**
	 * Full sanitisation of an already-merged array.
	 *
	 * @param array<string, mixed> $in      Input merged over defaults.
	 * @param int                  $max_cap Maximum results allowed.
	 * @return array<string, mixed>
	 */
	private static function sanitize( array $in, int $max_cap ): array {
		$out = self::sanitize_display( $in );

		$out['notes']               = self::text_block( $in['notes'] ?? '', 5000 );
		$out['source']              = in_array( $in['source'] ?? '', self::SOURCES, true ) ? $in['source'] : 'europepmc';
		$out['query']               = self::text_block( $in['query'] ?? '', self::MAX_QUERY );
		$out['year_from']           = self::year( $in['year_from'] ?? null );
		$out['year_to']             = self::year( $in['year_to'] ?? null );
		$out['include_preprints']   = (bool) ( $in['include_preprints'] ?? true );
		$out['exclude_types']       = array_values( array_intersect( array_keys( PubTypes::GROUPS ), is_array( $in['exclude_types'] ?? null ) ? $in['exclude_types'] : array() ) );
		$out['exclude_types_other'] = self::text_block( $in['exclude_types_other'] ?? '', 2000 );
		$out['max_results']         = self::int_between( $in['max_results'] ?? 500, 1, max( 1, $max_cap ), min( 500, $max_cap ) );
		$out['sort']                = in_array( $in['sort'] ?? '', SearchOptions::SORTS, true ) ? $in['sort'] : SearchOptions::SORT_NEWEST;
		$out['exclude_ids']         = self::text_block( $in['exclude_ids'] ?? '', 50000 );
		$out['include_ids']         = self::text_block( $in['include_ids'] ?? '', 50000 );
		$out['highlight']           = self::text_block( $in['highlight'] ?? '', 2000 );
		$out['search_link_text']    = sanitize_text_field( (string) ( $in['search_link_text'] ?? '' ) );
		$out['refresh']             = in_array( $in['refresh'] ?? '', self::REFRESH, true ) ? $in['refresh'] : 'inherit';

		$out['hide_published_preprints'] = (bool) ( $in['hide_published_preprints'] ?? true );

		return $out;
	}

	/**
	 * A setting value.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public function get( string $key ) {
		return $this->values[ $key ] ?? null;
	}

	/**
	 * All values, for storage.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return $this->values;
	}

	/**
	 * Fingerprint of the settings that change which records are fetched (not how they are shown).
	 * Stored with the results, so a list edited since its last refresh is known to need one.
	 */
	public function fetch_hash(): string {
		$keys = array( 'source', 'query', 'year_from', 'year_to', 'include_preprints', 'hide_published_preprints', 'exclude_types', 'exclude_types_other', 'max_results', 'sort', 'exclude_ids', 'include_ids' );
		return md5( (string) wp_json_encode( array_intersect_key( $this->values, array_flip( $keys ) ) ) );
	}

	/**
	 * Options for SourceInterface::search().
	 */
	public function search_options(): SearchOptions {
		return new SearchOptions(
			year_from: $this->values['year_from'],
			year_to: $this->values['year_to'],
			include_preprints: $this->values['include_preprints'],
			hide_published_preprints: $this->values['hide_published_preprints'],
			max_results: $this->values['max_results'],
			sort: $this->values['sort'],
		);
	}

	/**
	 * "Always exclude" identifiers.
	 *
	 * @return array<Identifier>
	 */
	public function exclude_ids(): array {
		return Identifier::parse_list( $this->values['exclude_ids'] )['ids'];
	}

	/**
	 * "Always include" identifiers.
	 *
	 * @return array<Identifier>
	 */
	public function include_ids(): array {
		return Identifier::parse_list( $this->values['include_ids'] )['ids'];
	}

	/**
	 * Highlight name forms, one per non-empty line.
	 *
	 * @return array<string>
	 */
	public function highlight_names(): array {
		return self::split( '/\R/', $this->values['highlight'] );
	}

	/**
	 * Lower-case publication type names to exclude.
	 *
	 * @return array<string, true>
	 */
	public function excluded_type_names(): array {
		return PubTypes::excluded_names( $this->values['exclude_types'], self::split( '/[\n,;]+/', $this->values['exclude_types_other'] ) );
	}

	/**
	 * Splits text and returns trimmed, non-empty parts.
	 *
	 * @param string $pattern Regular expression.
	 * @param string $text    Text.
	 * @return array<string>
	 */
	private static function split( string $pattern, string $text ): array {
		$parts = preg_split( $pattern, $text );
		return false === $parts ? array() : array_values( array_filter( array_map( 'trim', $parts ), static fn( string $part ): bool => '' !== $part ) );
	}

	/**
	 * Problems that stop the list from working, as translated messages.
	 *
	 * @return array<string>
	 */
	public function errors(): array {
		$errors = array();
		if ( '' === trim( $this->values['query'] ) ) {
			$errors[] = __( 'The query is empty. Enter a search query, or use "Build an author query".', 'lab-reflist' );
		}
		if ( null !== $this->values['year_from'] && null !== $this->values['year_to'] && $this->values['year_from'] > $this->values['year_to'] ) {
			$errors[] = __( 'The "from" year is later than the "to" year; they will be swapped.', 'lab-reflist' );
		}
		return $errors;
	}

	/**
	 * Non-fatal problems: identifier lines that could not be understood.
	 *
	 * @return array<string>
	 */
	public function warnings(): array {
		$warnings = array();
		$boxes    = array(
			'exclude_ids' => __( 'Always exclude', 'lab-reflist' ),
			'include_ids' => __( 'Always include', 'lab-reflist' ),
		);
		foreach ( $boxes as $key => $label ) {
			$invalid = Identifier::parse_list( $this->values[ $key ] )['invalid'];
			if ( array() !== $invalid ) {
				$warnings[] = sprintf(
					/* translators: 1: box name, 2: comma-separated lines. */
					__( '%1$s: these lines are not a PMID, PMCID, DOI or PPR id and are ignored: %2$s', 'lab-reflist' ),
					$label,
					implode( ', ', $invalid )
				);
			}
		}
		return $warnings;
	}

	/**
	 * Strips control characters (except tab and newline), normalises line endings and limits length.
	 * Text is otherwise stored exactly as entered and escaped on output.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Maximum length in characters.
	 */
	private static function text_block( $value, int $max ): string {
		$text = is_scalar( $value ) ? (string) $value : '';
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = (string) preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]/u', '', $text );
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			$text = mb_convert_encoding( $text, 'UTF-8', 'UTF-8' );
		}
		return trim( mb_substr( $text, 0, $max, 'UTF-8' ) );
	}

	/**
	 * A year between 1800 and 2200, or null.
	 *
	 * @param mixed $value Value.
	 */
	private static function year( $value ): ?int {
		if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
			return null;
		}
		$year = (int) $value;
		return $year >= 1800 && $year <= 2200 ? $year : null;
	}

	/**
	 * Integer clamped to a range; non-numeric input gives the default.
	 *
	 * @param mixed $value    Value.
	 * @param int   $min      Minimum.
	 * @param int   $max      Maximum.
	 * @param int   $fallback Value for non-numeric input.
	 */
	private static function int_between( $value, int $min, int $max, int $fallback ): int {
		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}
		return max( $min, min( $max, (int) $value ) );
	}
}
