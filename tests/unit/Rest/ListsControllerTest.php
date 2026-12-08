<?php
declare(strict_types=1);

namespace LabReflist\Tests\Rest;

use Brain\Monkey\Functions;
use LabReflist\Model\ListSettings;
use LabReflist\Rest\ListsController;
use LabReflist\Tests\TestCase;

final class ListsControllerTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_text_field' )->alias( 'trim' );
	}

	public function test_describe_gives_only_names_and_slugs(): void {
		$settings = ListSettings::from_stored(
			array(
				'query' => 'secret query',
				'views' => array(
					array(
						'name'   => 'Home page',
						'layout' => 'ul',
					),
				),
			),
			1000
		);

		$this->assertSame(
			array(
				'slug'  => 'team',
				'title' => 'Team publications',
				'views' => array(
					array(
						'slug' => 'home-page',
						'name' => 'Home page',
					),
				),
			),
			ListsController::describe( 'team', 'Team publications', $settings )
		);
	}

	public function test_an_untitled_list_is_named_by_its_slug(): void {
		$this->assertSame( 'team', ListsController::describe( 'team', '', ListSettings::from_stored( array(), 1000 ) )['title'] );
	}
}
