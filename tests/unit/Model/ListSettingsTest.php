<?php
declare(strict_types=1);

namespace LabReflist\Tests\Model;

use Brain\Monkey\Functions;
use LabReflist\Model\Identifier;
use LabReflist\Model\ListSettings;
use LabReflist\Model\SearchOptions;
use LabReflist\Support\PubTypes;
use LabReflist\Tests\TestCase;

final class ListSettingsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_text_field' )->alias( static fn( $s ): string => trim( strip_tags( (string) $s ) ) );
	}

	public function test_new_list_defaults(): void {
		$s = ListSettings::from_stored( '', 1000 );
		$this->assertSame( 'europepmc', $s->get( 'source' ) );
		$this->assertTrue( $s->get( 'include_preprints' ) );
		$this->assertTrue( $s->get( 'hide_published_preprints' ) );
		$this->assertSame( PubTypes::DEFAULT_EXCLUDED, $s->get( 'exclude_types' ) );
		$this->assertSame( 500, $s->get( 'max_results' ) );
		$this->assertSame( SearchOptions::SORT_NEWEST, $s->get( 'sort' ) );
		$this->assertSame( 6, $s->get( 'authors_shown' ) );
		$this->assertSame( 'ol', $s->get( 'layout' ) );
		$this->assertTrue( $s->get( 'link_doi' ) );
		$this->assertFalse( $s->get( 'new_tab' ) );
		$this->assertSame( 'inherit', $s->get( 'refresh' ) );
	}

	public function test_global_display_defaults_apply_to_unsaved_keys_only(): void {
		$display = array(
			'layout'        => 'ul',
			'authors_shown' => 3,
		);
		$s       = ListSettings::from_stored( array( 'layout' => 'p' ), 1000, $display );
		$this->assertSame( 'p', $s->get( 'layout' ) );
		$this->assertSame( 3, $s->get( 'authors_shown' ) );
	}

	public function test_absent_checkboxes_mean_off(): void {
		$s = ListSettings::from_input( array( 'query' => 'q' ), 1000 );
		$this->assertFalse( $s->get( 'include_preprints' ) );
		$this->assertFalse( $s->get( 'link_doi' ) );
	}

	public function test_query_is_stored_as_typed_except_control_characters(): void {
		$query = "AUTH:\"Lochmüller H\" AND (AFF:\"Ottawa\" OR <x>)\r\nNOT foo\x07";
		$s     = ListSettings::from_input( array( 'query' => $query ), 1000 );
		$this->assertSame( "AUTH:\"Lochmüller H\" AND (AFF:\"Ottawa\" OR <x>)\nNOT foo", $s->get( 'query' ) );
	}

	public function test_invalid_values_fall_back(): void {
		$s = ListSettings::from_input(
			array(
				'source'        => 'scopus',
				'layout'        => 'table',
				'sort'          => 'random',
				'refresh'       => 'hourly',
				'year_from'     => '1066',
				'year_to'       => 'abc',
				'max_results'   => '50000',
				'authors_shown' => '-3',
				'exclude_types' => array( 'errata', 'unknown' ),
			),
			800
		);
		$this->assertSame( 'europepmc', $s->get( 'source' ) );
		$this->assertSame( 'ol', $s->get( 'layout' ) );
		$this->assertSame( SearchOptions::SORT_NEWEST, $s->get( 'sort' ) );
		$this->assertSame( 'inherit', $s->get( 'refresh' ) );
		$this->assertNull( $s->get( 'year_from' ) );
		$this->assertNull( $s->get( 'year_to' ) );
		$this->assertSame( 800, $s->get( 'max_results' ) );
		$this->assertSame( 0, $s->get( 'authors_shown' ) );
		$this->assertSame( array( 'errata' ), $s->get( 'exclude_types' ) );
		$this->assertSame( 3, $s->get( 'heading_level' ) );
	}

	public function test_heading_level_is_kept_between_2_and_6(): void {
		$this->assertSame( 2, ListSettings::sanitize_display( array( 'heading_level' => '2' ) )['heading_level'] );
		$this->assertSame( 6, ListSettings::sanitize_display( array( 'heading_level' => '6' ) )['heading_level'] );
		$this->assertSame( 2, ListSettings::sanitize_display( array( 'heading_level' => '1' ) )['heading_level'] );
		$this->assertSame( 6, ListSettings::sanitize_display( array( 'heading_level' => '7' ) )['heading_level'] );
		$this->assertSame( 3, ListSettings::sanitize_display( array( 'heading_level' => 'h4' ) )['heading_level'] );
	}

	public function test_errors_and_warnings(): void {
		$s = ListSettings::from_input(
			array(
				'query'       => '  ',
				'year_from'   => '2024',
				'year_to'     => '2020',
				'exclude_ids' => "12345678\nnot an id\n10.1000/xyz # ok",
			),
			1000
		);
		$this->assertCount( 2, $s->errors() );
		$this->assertCount( 1, $s->warnings() );
		$this->assertStringContainsString( 'not an id', $s->warnings()[0] );
		$this->assertCount( 2, $s->exclude_ids() );
		$this->assertContainsOnlyInstancesOf( Identifier::class, $s->exclude_ids() );
	}

	public function test_search_options_and_helpers(): void {
		$s = ListSettings::from_input(
			array(
				'query'                    => 'q',
				'year_from'                => '2020',
				'include_preprints'        => '1',
				'hide_published_preprints' => '',
				'max_results'              => '25',
				'sort'                     => SearchOptions::SORT_ADDED,
				'highlight'                => "Lochmüller H\n\n  Lochmuller H  ",
				'exclude_types'            => array( 'letters' ),
				'exclude_types_other'      => 'News; Clinical Trial Protocol',
			),
			1000
		);
		$o = $s->search_options();
		$this->assertSame( 2020, $o->year_from );
		$this->assertTrue( $o->include_preprints );
		$this->assertFalse( $o->hide_published_preprints );
		$this->assertSame( 25, $o->max_results );
		$this->assertSame( SearchOptions::SORT_ADDED, $o->sort );
		$this->assertSame( array( 'Lochmüller H', 'Lochmuller H' ), $s->highlight_names() );
		$this->assertSame( array( 'letter', 'news', 'clinical trial protocol' ), array_keys( $s->excluded_type_names() ) );
	}

	public function test_fetch_hash_changes_with_search_settings_only(): void {
		Functions\when( 'wp_json_encode' )->alias( static fn( $data ) => json_encode( $data ) );
		$base = array(
			'query'  => 'AUTH:"Smith J"',
			'layout' => 'ol',
		);
		$hash = ListSettings::from_stored( $base, 1000 )->fetch_hash();

		$this->assertSame( $hash, ListSettings::from_stored( $base, 1000 )->fetch_hash() );
		$display_only = array(
			'layout'    => 'ul',
			'highlight' => 'Smith J',
			'refresh'   => 'weekly',
		);
		$this->assertSame(
			$hash,
			ListSettings::from_stored( array_merge( $base, $display_only ), 1000 )->fetch_hash(),
			'Display and schedule settings do not need a new fetch'
		);
		foreach ( array(
			'query'       => 'AUTH:"Jones K"',
			'source'      => 'pubmed',
			'year_from'   => 2020,
			'max_results' => 10,
			'sort'        => SearchOptions::SORT_OLDEST,
			'include_ids' => 'PMID:123',
		) as $key => $value ) {
			$this->assertNotSame( $hash, ListSettings::from_stored( array_merge( $base, array( $key => $value ) ), 1000 )->fetch_hash(), $key );
		}
	}

	public function test_views_from_input(): void {
		$s = ListSettings::from_input(
			array(
				'query'  => 'q',
				'layout' => 'ol',
				'views'  => array(
					array(
						'name'       => 'Home page',
						'slug'       => '',
						'layout'     => 'ul',
						'limit'      => '5',
						'years_from' => '2026',
						'years_to'   => '2020',
						'link_doi'   => '1',
					),
					array(
						'name' => 'Home page',
						'slug' => 'home-page',
					),
					array(
						'name' => 'Default',
						'slug' => 'default',
					),
					array(
						'name'   => 'Old one',
						'delete' => '1',
					),
					'new' => array(
						'name' => '',
						'slug' => '',
					),
				),
			),
			1000
		);

		$views = $s->views();
		$this->assertSame( array( 'home-page', 'home-page-2', 'default-2' ), array_column( $views, 'slug' ), 'Slugs are unique and "default" is reserved; empty and deleted views are dropped' );
		$this->assertSame( 'Home page', $views[0]['name'] );

		$home = $s->view( 'home-page' );
		$this->assertNotNull( $home );
		$this->assertSame( 'ul', $home['layout'] );
		$this->assertSame( 5, $home['limit'] );
		$this->assertSame( 2020, $home['years_from'], 'A reversed year range is put in order' );
		$this->assertSame( 2026, $home['years_to'] );
		$this->assertTrue( $home['link_doi'] );
		$this->assertFalse( $home['link_pubmed'], 'An unticked checkbox in a view is off' );
		$this->assertArrayNotHasKey( 'name', $home );

		$this->assertSame( 'ol', $s->view( '' )['layout'] ?? null );
		$this->assertSame( $s->view( '' ), $s->view( 'default' ) );
		$this->assertNull( $s->view( 'nope' ) );
	}

	public function test_views_are_capped_and_survive_storage(): void {
		$input = array( 'views' => array() );
		for ( $i = 1; $i <= ListSettings::MAX_VIEWS + 3; ++$i ) {
			$input['views'][] = array( 'name' => 'View ' . $i );
		}
		$s = ListSettings::from_input( $input, 1000 );
		$this->assertCount( ListSettings::MAX_VIEWS, $s->views() );

		$again = ListSettings::from_stored( $s->to_array(), 1000 );
		$this->assertSame( $s->to_array(), $again->to_array() );
	}

	public function test_stored_view_missing_keys_take_the_default_view(): void {
		$s = ListSettings::from_stored(
			array(
				'layout'        => 'p',
				'authors_shown' => 3,
				'views'         => array(
					array(
						'name'   => 'Short',
						'layout' => 'ul',
					),
				),
			),
			1000
		);

		$view = $s->view( 'short' );
		$this->assertSame( 'ul', $view['layout'] ?? null );
		$this->assertSame( 3, $view['authors_shown'] ?? null );
		$this->assertSame( 0, $view['limit'] ?? null );
	}

	public function test_views_do_not_change_the_fetch_hash(): void {
		$base = array( 'query' => 'q' );
		$hash = ListSettings::from_stored( $base, 1000 )->fetch_hash();
		$more = array(
			'views' => array( array( 'name' => 'Home' ) ),
			'limit' => 5,
		);
		$with = ListSettings::from_stored( array_merge( $base, $more ), 1000 );
		$this->assertSame( $hash, $with->fetch_hash() );
	}

	public function test_slugify(): void {
		$this->assertSame( 'home-page', ListSettings::slugify( '  Home Page! ' ) );
		$this->assertSame( '2024-only', ListSettings::slugify( '2024 only' ) );
		$this->assertSame( '', ListSettings::slugify( '***' ) );
	}

	public function test_resolve_view_prefers_the_lists_own_view_then_shared(): void {
		$s = ListSettings::from_stored(
			array(
				'layout' => 'ol',
				'views'  => array(
					array(
						'name'   => 'Sidebar',
						'layout' => 'p',
					),
				),
			),
			1000
		);

		$shared = ListSettings::sanitize_views(
			array(
				array(
					'name'   => 'Sidebar',
					'layout' => 'ul',
				),
				array(
					'name'  => 'Compact',
					'limit' => 3,
				),
			),
			array_merge( ListSettings::view_filter_defaults(), ListSettings::sanitize_display( array() ) )
		);

		$this->assertSame( 'p', $s->resolve_view( 'sidebar', $shared )['layout'] ?? null, "The list's own view wins" );
		$this->assertSame( 3, $s->resolve_view( 'compact', $shared )['limit'] ?? null );
		$this->assertArrayNotHasKey( 'name', (array) $s->resolve_view( 'compact', $shared ) );
		$this->assertSame( $s->view( '' ), $s->resolve_view( '', $shared ) );
		$this->assertNull( $s->resolve_view( 'nope', $shared ) );
		$this->assertNull( $s->view( 'compact' ), 'view() alone never looks at shared views' );
	}
}
