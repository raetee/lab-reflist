<?php
declare(strict_types=1);

namespace LabReflist\Tests\Render;

use Brain\Monkey\Functions;
use LabReflist\Model\ListSettings;
use LabReflist\Model\Record;
use LabReflist\Render\Renderer;
use LabReflist\Tests\TestCase;

final class RendererTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_text_field' )->alias( static fn( $s ): string => trim( strip_tags( (string) $s ) ) );
	}

	/** @return array<Record> */
	private static function records(): array {
		return array(
			new Record( uid: 'MED:1', year: 2026 ),
			new Record( uid: 'MED:2', year: 2025 ),
			new Record( uid: 'MED:3', year: 2025 ),
			new Record( uid: 'MED:4', year: 2023 ),
			new Record( uid: 'MED:5' ),
		);
	}

	/**
	 * @param array<Record> $records Records.
	 * @return array<string>
	 */
	private static function uids( array $records ): array {
		return array_map( static fn( Record $r ): string => $r->uid, $records );
	}

	public function test_select_applies_years_then_limit(): void {
		$this->assertSame(
			array( 'MED:1', 'MED:2', 'MED:3', 'MED:4', 'MED:5' ),
			self::uids(
				Renderer::select(
					self::records(),
					array(
						'years' => null,
						'limit' => 0,
					)
				)
			)
		);
		$this->assertSame(
			array( 'MED:2', 'MED:3' ),
			self::uids(
				Renderer::select(
					self::records(),
					array(
						'years' => array( 2024, 2025 ),
						'limit' => 0,
					)
				)
			),
			'Records without a year are left out when a year range is given'
		);
		$this->assertSame(
			array( 'MED:1', 'MED:2' ),
			self::uids(
				Renderer::select(
					self::records(),
					array(
						'years' => array( 2025, 9999 ),
						'limit' => 2,
					)
				)
			)
		);
	}

	public function test_groups_by_year_with_continuous_numbering(): void {
		$items = array_map(
			static fn( Record $r ): array => array(
				'year' => $r->year,
				'html' => $r->uid,
			),
			self::records()
		);

		$groups = Renderer::groups( array_slice( $items, 0, 3 ), true, 1 );
		$this->assertCount( 2, $groups );
		$this->assertSame( 2026, $groups[0]['year'] );
		$this->assertSame( 1, $groups[0]['start'] );
		$this->assertSame( array( 'MED:2', 'MED:3' ), $groups[1]['items'] );
		$this->assertSame( 2, $groups[1]['start'] );

		$hidden = Renderer::groups( array_slice( $items, 3 ), true, 4 );
		$this->assertSame( 2023, $hidden[0]['year'] );
		$this->assertSame( 4, $hidden[0]['start'], 'Numbering continues after the "Show all" split' );
		$this->assertNull( $hidden[1]['year'] );
		$this->assertSame( 5, $hidden[1]['start'] );
	}

	public function test_order_by_year_gives_each_year_one_heading(): void {
		// Stored order as sorted by date added (or by an older version): years interleave.
		$records = array(
			new Record( uid: 'MED:1', year: 2026 ),
			new Record( uid: 'MED:2' ),
			new Record( uid: 'MED:3', year: 2025 ),
			new Record( uid: 'MED:4', year: 2027 ),
			new Record( uid: 'MED:5', year: 2026 ),
			new Record( uid: 'MED:6', year: 2025 ),
		);

		$newest = Renderer::order_by_year( $records, false );
		$this->assertSame( array( 'MED:4', 'MED:1', 'MED:5', 'MED:3', 'MED:6', 'MED:2' ), self::uids( $newest ) );

		$items  = array_map(
			static fn( Record $r ): array => array(
				'year' => $r->year,
				'html' => $r->uid,
			),
			$newest
		);
		$groups = Renderer::groups( $items, true, 1 );
		$this->assertSame( array( 2027, 2026, 2025, null ), array_column( $groups, 'year' ) );

		$oldest = Renderer::order_by_year( $records, true );
		$this->assertSame( array( 'MED:3', 'MED:6', 'MED:1', 'MED:5', 'MED:4', 'MED:2' ), self::uids( $oldest ) );
	}

	public function test_groups_without_years_is_one_group(): void {
		$items  = array(
			array(
				'year' => 2026,
				'html' => 'a',
			),
			array(
				'year' => 2025,
				'html' => 'b',
			),
		);
		$groups = Renderer::groups( $items, false, 1 );
		$this->assertCount( 1, $groups );
		$this->assertNull( $groups[0]['year'] );
		$this->assertSame( array( 'a', 'b' ), $groups[0]['items'] );
		$this->assertSame( array(), Renderer::groups( array(), true, 1 ) );
	}

	public function test_display_options_for_a_named_view(): void {
		$settings = ListSettings::from_stored(
			array(
				'layout'           => 'ol',
				'highlight'        => 'Lochmüller H',
				'initial_show'     => 10,
				'search_link_text' => 'More',
				'views'            => array(
					array(
						'name'       => 'Home page',
						'layout'     => 'ul',
						'limit'      => 3,
						'years_from' => 2020,
					),
				),
			),
			1000
		);

		$display = Renderer::display_options( $settings, 'home-page' );
		$this->assertSame( 'ul', $display['layout'] );
		$this->assertSame( 3, $display['limit'] );
		$this->assertSame( array( 2020, 9999 ), $display['years'] );
		$this->assertSame( 10, $display['initial_show'], 'Keys the view never saved come from the default view' );
		$this->assertContains( 'Lochmüller H', $display['highlight'], 'Highlight names are shared by all views' );
		$this->assertSame( 'More', $display['search_link_text'] );
		$this->assertArrayNotHasKey( 'query', $display );

		$this->assertSame( 'ol', Renderer::display_options( $settings, 'missing' )['layout'], 'An unknown view falls back to the default view' );
	}

	public function test_display_options_default_view(): void {
		$display = Renderer::display_options( ListSettings::from_stored( array(), 1000 ) );
		$this->assertSame( 0, $display['limit'] );
		$this->assertNull( $display['years'] );
		$this->assertSame( '', $display['search_link_text'] );

		$capped = Renderer::display_options( ListSettings::from_stored( array( 'years_to' => 2019 ), 1000 ) );
		$this->assertSame( array( 0, 2019 ), $capped['years'] );
	}

	public function test_display_options_use_a_shared_view_with_the_lists_highlights(): void {
		$settings = ListSettings::from_stored( array( 'highlight' => 'Smith J' ), 1000 );
		$shared   = ListSettings::sanitize_views(
			array(
				array(
					'name'   => 'Sidebar',
					'layout' => 'ul',
					'limit'  => 5,
				),
			),
			array_merge( ListSettings::view_filter_defaults(), ListSettings::sanitize_display( array() ) )
		);

		$display = Renderer::display_options( $settings, 'sidebar', $shared );
		$this->assertSame( 'ul', $display['layout'] );
		$this->assertSame( 5, $display['limit'] );
		$this->assertSame( array( 'Smith J' ), $display['highlight'] );
	}
}
