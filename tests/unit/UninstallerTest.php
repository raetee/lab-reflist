<?php
declare(strict_types=1);

namespace LabReflist\Tests;

use Brain\Monkey\Functions;
use LabReflist\Uninstaller;

final class UninstallerTest extends TestCase {

	public function test_nothing_is_deleted_unless_the_site_asked_for_it(): void {
		Functions\when( 'get_option' )->justReturn( array( 'delete_on_uninstall' => false ) );
		Functions\expect( 'get_posts' )->never();
		Functions\expect( 'wp_delete_post' )->never();
		Functions\expect( 'delete_option' )->never();
		Uninstaller::site();
		$this->addToAssertionCount( 3 );
	}
}
