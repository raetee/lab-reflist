<?php
declare(strict_types=1);

namespace LabReflist\Tests\Refresh;

use Brain\Monkey\Functions;
use LabReflist\Model\ListSettings;
use LabReflist\Model\Record;
use LabReflist\Model\SearchOptions;
use LabReflist\Refresh\Pipeline;
use LabReflist\Tests\TestCase;

final class PipelineTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_text_field' )->alias( 'trim' );
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
	}

	/**
	 * @param array<string, mixed> $input Settings.
	 */
	private static function settings( array $input = array() ): ListSettings {
		return ListSettings::from_input(
			array_merge(
				array(
					'query'                    => 'q',
					'include_preprints'        => '1',
					'hide_published_preprints' => '1',
					'exclude_types'            => array( 'errata' ),
				),
				$input
			),
			1000
		);
	}

	private static function rec( string $uid, string $date, array $extra = array() ): Record {
		$base = array(
			'uid'      => $uid,
			'pub_date' => $date,
			'year'     => (int) substr( $date, 0, 4 ),
		);
		return new Record( ...array_merge( $base, $extra ) );
	}

	/** Extra fields for a preprint. */
	private static function preprint( array $extra ): array {
		return array_merge( $extra, array( 'is_preprint' => true ) );
	}

	/** @param array<Record> $records */
	private static function uids( array $records ): array {
		return array_map( static fn( Record $r ): string => $r->uid, $records );
	}

	public function test_sorts_newest_first_by_default_and_oldest_on_request(): void {
		$found = array( self::rec( 'MED:1', '2020-01-01' ), self::rec( 'MED:2', '2022-05-01' ), self::rec( 'MED:3', '2021-03-01' ) );
		$this->assertSame( array( 'MED:2', 'MED:3', 'MED:1' ), self::uids( Pipeline::process( $found, array(), self::settings() )->records ) );
		$this->assertSame( array( 'MED:1', 'MED:3', 'MED:2' ), self::uids( Pipeline::process( $found, array(), self::settings( array( 'sort' => SearchOptions::SORT_OLDEST ) ) )->records ) );
	}

	public function test_sort_uses_the_citation_year_before_the_date(): void {
		// Published online in December 2025 but in a 2026 issue: it reads "2026", so it sorts with 2026.
		$found = array(
			self::rec( 'MED:1', '2026-03-01' ),
			self::rec( 'MED:2', '2025-12-15', array( 'year' => 2026 ) ),
			self::rec( 'MED:3', '2025-12-20' ),
			self::rec( 'MED:4', '2026-01-10' ),
		);
		$this->assertSame( array( 'MED:1', 'MED:4', 'MED:2', 'MED:3' ), self::uids( Pipeline::sort( $found, SearchOptions::SORT_NEWEST ) ) );
		$this->assertSame( array( 'MED:3', 'MED:2', 'MED:4', 'MED:1' ), self::uids( Pipeline::sort( $found, SearchOptions::SORT_OLDEST ) ) );
	}

	public function test_sort_by_date_added(): void {
		$found = array(
			self::rec( 'MED:1', '2025-01-01', array( 'added_date' => '2024-11-01' ) ),
			self::rec( 'MED:2', '2024-01-01', array( 'added_date' => '2024-12-01' ) ),
		);
		$this->assertSame( array( 'MED:2', 'MED:1' ), self::uids( Pipeline::sort( $found, SearchOptions::SORT_ADDED ) ) );
	}

	public function test_exclude_ids_beat_include_ids(): void {
		$found    = array( self::rec( 'MED:1', '2020-01-01', array( 'pmid' => '1' ) ), self::rec( 'MED:2', '2021-01-01', array( 'pmid' => '2' ) ) );
		$included = array( self::rec( 'MED:3', '2019-01-01', array( 'pmid' => '3' ) ) );
		$result   = Pipeline::process( $found, $included, self::settings( array( 'exclude_ids' => "2 # namesake\n3" ) ) );
		$this->assertSame( array( 'MED:1' ), self::uids( $result->records ) );
		$this->assertSame( 2, $result->stats['excluded_ids'] );
		$this->assertSame( 1, $result->stats['included'] );
	}

	public function test_pub_type_filter_skips_included_records(): void {
		$erratum  = self::rec( 'MED:1', '2020-01-01', array( 'pub_types' => array( 'Published Erratum' ) ) );
		$included = self::rec( 'MED:2', '2020-01-01', array( 'pub_types' => array( 'published erratum' ) ) );
		$result   = Pipeline::process( array( $erratum ), array( $included ), self::settings() );
		$this->assertSame( array( 'MED:2' ), self::uids( $result->records ) );
		$this->assertSame( 1, $result->stats['excluded_types'] );
	}

	public function test_other_types_text_is_used(): void {
		$r = self::rec( 'MED:1', '2020-01-01', array( 'pub_types' => array( 'Clinical Trial Protocol' ) ) );
		$this->assertSame( array(), Pipeline::process( array( $r ), array(), self::settings( array( 'exclude_types_other' => 'clinical trial protocol, news' ) ) )->records );
	}

	public function test_doi_duplicates_keep_the_journal_article(): void {
		$preprint = self::rec( 'PPR:PPR1', '2020-01-01', self::preprint( array( 'doi' => '10.1/X' ) ) );
		$article  = self::rec( 'MED:1', '2020-06-01', array( 'doi' => '10.1/x' ) );
		$result   = Pipeline::process( array( $preprint, $article ), array(), self::settings( array( 'hide_published_preprints' => '' ) ) );
		$this->assertSame( array( 'MED:1' ), self::uids( $result->records ) );
		$this->assertSame( 1, $result->stats['duplicates'] );
	}

	public function test_preprint_title_match_only_when_hiding_published_preprints(): void {
		$title    = 'Gene therapy for limb-girdle muscular dystrophy';
		$preprint = self::rec( 'PPR:PPR1', '2021-01-01', self::preprint( array( 'title' => $title ) ) );
		$article  = self::rec( 'MED:1', '2022-02-01', array( 'title' => 'Gene therapy for <i>limb-girdle</i> muscular dystrophy.' ) );
		$this->assertSame( array( 'MED:1' ), self::uids( Pipeline::process( array( $preprint, $article ), array(), self::settings() )->records ) );
		$this->assertCount( 2, Pipeline::process( array( $preprint, $article ), array(), self::settings( array( 'hide_published_preprints' => '' ) ) )->records );

		$old_preprint = $preprint->with( array( 'year' => 2015 ) );
		$this->assertCount( 2, Pipeline::process( array( $old_preprint, $article ), array(), self::settings() )->records, 'Years too far apart' );
	}

	public function test_short_titles_are_not_matched(): void {
		$preprint = self::rec( 'PPR:PPR1', '2021-01-01', self::preprint( array( 'title' => 'Editorial' ) ) );
		$article  = self::rec( 'MED:1', '2021-02-01', array( 'title' => 'Editorial' ) );
		$this->assertCount( 2, Pipeline::process( array( $preprint, $article ), array(), self::settings() )->records );
	}

	public function test_cap_never_drops_included_records(): void {
		$found    = array( self::rec( 'MED:1', '2024-01-01' ), self::rec( 'MED:2', '2023-01-01' ), self::rec( 'MED:3', '2022-01-01' ) );
		$included = array( self::rec( 'MED:9', '2000-01-01' ) );
		$result   = Pipeline::process( $found, $included, self::settings( array( 'max_results' => 2 ) ) );
		$this->assertSame( array( 'MED:1', 'MED:9' ), self::uids( $result->records ) );
		$this->assertSame( 2, $result->stats['capped'] );
	}

	public function test_exclude_line(): void {
		$this->assertSame( '12345', Pipeline::exclude_line( self::rec( 'MED:12345', '2020-01-01', array( 'pmid' => '12345' ) ) ) );
		$this->assertSame( 'PPR123', Pipeline::exclude_line( self::rec( 'PPR:PPR123', '2020-01-01' ) ) );
	}
}
