<?php
declare(strict_types=1);

namespace LabReflist\Tests\Frontend;

use Brain\Monkey\Functions;
use LabReflist\Frontend\Shortcode;
use LabReflist\Model\ListSettings;
use LabReflist\Tests\TestCase;

final class ShortcodeTest extends TestCase {

	private ListSettings $settings;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_text_field' )->alias( 'trim' );
		$this->settings = ListSettings::from_stored( array( 'views' => array( array( 'name' => 'Home page' ) ) ), 1000 );
	}

	public function test_visitors_never_see_a_notice(): void {
		Functions\when( 'current_user_can' )->justReturn( false );
		$atts = array(
			'list'  => 'x',
			'limit' => '5',
		);
		$this->assertSame( '', Shortcode::notice_for_editors( $atts, 'nope', $this->settings ) );
	}

	public function test_editors_see_nothing_for_a_valid_shortcode(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		$this->assertSame( '', Shortcode::notice_for_editors( array( 'list' => 'x' ), '', $this->settings ) );
		$this->assertSame(
			'',
			Shortcode::notice_for_editors(
				array(
					'list' => 'x',
					'view' => 'home-page',
				),
				'home-page',
				$this->settings
			)
		);
	}

	public function test_editors_are_told_about_unknown_views_and_attributes(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		$notice = Shortcode::notice_for_editors(
			array(
				'list'   => 'x',
				'view'   => 'nope',
				'limit'  => '5',
				'layout' => 'ul',
			),
			'nope',
			$this->settings
		);
		$this->assertStringContainsString( 'no view &quot;nope&quot;', $notice );
		$this->assertStringContainsString( 'limit, layout', $notice );
	}

	public function test_a_shared_view_is_a_known_view(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		$shared = ListSettings::sanitize_views( array( array( 'name' => 'Sidebar' ) ), ListSettings::view_filter_defaults() );
		$atts   = array(
			'list' => 'x',
			'view' => 'sidebar',
		);
		$this->assertSame( '', Shortcode::notice_for_editors( $atts, 'sidebar', $this->settings, $shared ) );
		$this->assertStringContainsString( 'no view', Shortcode::notice_for_editors( $atts, 'sidebar', $this->settings ) );
	}
}
