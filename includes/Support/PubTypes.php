<?php
/**
 * Publication-type groups offered in "Exclude publication types", with every spelling the sources use.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Support;

use LabReflist\Model\Record;

/**
 * Europe PMC and PubMed name the same types slightly differently (e.g. "expression of concern" and
 * "expression-of-concern"; PubMed renamed "Retraction of Publication" to "Retraction Notice"). Each group
 * lists all spellings seen in live data on 2026-12-07, in lower case.
 */
final class PubTypes {

	public const GROUPS = array(
		'errata'             => array( 'published erratum', 'erratum', 'correction' ),
		'retraction_notices' => array( 'retraction notice', 'retraction of publication' ),
		'retracted'          => array( 'retracted publication', 'retracted article' ),
		'concern'            => array( 'expression of concern', 'expression-of-concern' ),
		'comments'           => array( 'comment', 'article-commentary' ),
		'editorials'         => array( 'editorial' ),
		'letters'            => array( 'letter' ),
		'news'               => array( 'news' ),
		'reviews'            => array( 'review', 'systematic review', 'review-article' ),
		'case_reports'       => array( 'case reports', 'case-report' ),
	);

	/** Excluded by default for new lists. */
	public const DEFAULT_EXCLUDED = array( 'errata', 'retraction_notices' );

	/**
	 * Group key => translated label.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'errata'             => __( 'Errata and corrections', 'lab-reflist' ),
			'retraction_notices' => __( 'Retraction notices', 'lab-reflist' ),
			'retracted'          => __( 'Retracted papers', 'lab-reflist' ),
			'concern'            => __( 'Expressions of concern', 'lab-reflist' ),
			'comments'           => __( 'Comments', 'lab-reflist' ),
			'editorials'         => __( 'Editorials', 'lab-reflist' ),
			'letters'            => __( 'Letters', 'lab-reflist' ),
			'news'               => __( 'News', 'lab-reflist' ),
			'reviews'            => __( 'Reviews', 'lab-reflist' ),
			'case_reports'       => __( 'Case reports', 'lab-reflist' ),
		);
	}

	/**
	 * All type names (lower case) to exclude for the chosen groups plus extra names.
	 *
	 * @param array<string> $groups Group keys.
	 * @param array<string> $extra  Extra type names, any case.
	 * @return array<string, true> Lower-case type name => true.
	 */
	public static function excluded_names( array $groups, array $extra = array() ): array {
		$names = array();
		foreach ( $groups as $group ) {
			foreach ( self::GROUPS[ $group ] ?? array() as $name ) {
				$names[ $name ] = true;
			}
		}
		foreach ( $extra as $name ) {
			$name = strtolower( trim( $name ) );
			if ( '' !== $name ) {
				$names[ $name ] = true;
			}
		}
		return $names;
	}

	/**
	 * The first of the record's types that is excluded, or "" if none.
	 *
	 * @param Record              $record Record.
	 * @param array<string, true> $names  Output of excluded_names().
	 */
	public static function excluded_type( Record $record, array $names ): string {
		foreach ( $record->pub_types as $type ) {
			if ( isset( $names[ strtolower( $type ) ] ) ) {
				return $type;
			}
		}
		return '';
	}
}
