<?php
declare(strict_types=1);

namespace LabReflist\Tests\Refresh;

use LabReflist\Refresh\Schedule;
use LabReflist\Tests\TestCase;

final class ScheduleTest extends TestCase {

	public function test_interval_uses_list_setting_or_site_default(): void {
		$this->assertSame( 21600, Schedule::interval( '6h', 'weekly' ) );
		$this->assertSame( 604800, Schedule::interval( 'inherit', 'weekly' ) );
		$this->assertSame( 86400, Schedule::interval( 'inherit', 'nonsense' ), 'Unknown values fall back to daily' );
	}

	public function test_backoff_doubles_and_is_capped(): void {
		$this->assertSame( 900, Schedule::backoff( 1 ) );
		$this->assertSame( 1800, Schedule::backoff( 2 ) );
		$this->assertSame( 3600, Schedule::backoff( 3 ) );
		$this->assertSame( 900, Schedule::backoff( 0 ), 'At least one failure is assumed' );
		$this->assertSame( Schedule::BACKOFF_MAX, Schedule::backoff( 11 ) );
		$this->assertSame( Schedule::BACKOFF_MAX, Schedule::backoff( 1000 ) );
	}

	public function test_needs_refresh(): void {
		$this->assertTrue( Schedule::needs_refresh( array(), 'h1' ), 'Never refreshed' );
		$this->assertTrue(
			Schedule::needs_refresh(
				array(
					'time' => 100,
					'hash' => 'old',
				),
				'h1'
			),
			'Settings changed'
		);
		$this->assertFalse(
			Schedule::needs_refresh(
				array(
					'time' => 100,
					'hash' => 'h1',
				),
				'h1'
			)
		);
	}

	public function test_next_due(): void {
		$meta = array(
			'time' => 1000,
			'hash' => 'h',
		);
		$this->assertSame( 1000 + 3600, Schedule::next_due( $meta, array( 'state' => 'ok' ), 'h', 3600 ) );
		$this->assertSame( 0, Schedule::next_due( $meta, array(), 'changed', 3600 ), 'Changed settings are due now' );
		$this->assertSame( 0, Schedule::next_due( array(), array(), 'h', 3600 ), 'No results yet: due now' );

		$failing = array(
			'state'        => 'error',
			'next_attempt' => 5000,
		);
		$this->assertSame( 5000, Schedule::next_due( $meta, $failing, 'h', 3600 ), 'A failing list waits for its back-off' );
		$this->assertSame( 5000, Schedule::next_due( array(), $failing, 'h', 3600 ), 'Even without results' );
	}
}
