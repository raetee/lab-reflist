<?php
declare(strict_types=1);

namespace LabReflist\Tests\Cron;

use Brain\Monkey\Functions;
use LabReflist\Admin\PostType;
use LabReflist\Cron\Runner;
use LabReflist\Model\ListSettings;
use LabReflist\Storage\ResultStore;
use LabReflist\Tests\FakeWordPress;
use LabReflist\Tests\TestCase;

final class RunnerTest extends TestCase {

	private FakeWordPress $wp;

	protected function setUp(): void {
		parent::setUp();
		$this->wp = new FakeWordPress();
		$this->wp->install();
		Functions\when( 'get_posts' )->justReturn( array( 1, 2, 3, 4 ) );
	}

	/**
	 * Gives a list stored results fetched at $time with its current settings.
	 *
	 * @param int    $id      List id.
	 * @param int    $time    Time of the last refresh.
	 * @param string $refresh Refresh setting.
	 */
	private function refreshed( int $id, int $time, string $refresh = 'daily' ): void {
		$this->wp->meta[ $id ][ ListSettings::META_KEY ] = array(
			'query'   => 'q' . $id,
			'refresh' => $refresh,
		);

		$this->wp->meta[ $id ][ ResultStore::META ] = array(
			'time' => $time,
			'hash' => PostType::settings( $id )->fetch_hash(),
		);
	}

	public function test_due_lists_most_overdue_first(): void {
		$now = 10 * DAY_IN_SECONDS;
		// 1 is fresh, 2 is a day overdue, 3 an hour overdue, 4 was never refreshed (due now).
		$this->refreshed( 1, $now - HOUR_IN_SECONDS );
		$this->refreshed( 2, $now - 2 * DAY_IN_SECONDS );
		$this->refreshed( 3, $now - 7 * HOUR_IN_SECONDS, '6h' );
		$this->wp->meta[4][ ListSettings::META_KEY ] = array( 'query' => 'q4' );

		$this->assertSame( array( 4, 2, 3 ), Runner::due_lists( $now ) );
	}

	public function test_changed_settings_make_a_list_due(): void {
		$now = 10 * DAY_IN_SECONDS;
		foreach ( array( 1, 2, 3, 4 ) as $id ) {
			$this->refreshed( $id, $now - HOUR_IN_SECONDS );
		}
		$this->wp->meta[3][ ListSettings::META_KEY ]['query'] = 'edited';
		$this->assertSame( array( 3 ), Runner::due_lists( $now ) );
	}

	public function test_failing_list_waits_for_backoff(): void {
		$now = 10 * DAY_IN_SECONDS;
		foreach ( array( 1, 2, 3, 4 ) as $id ) {
			$this->refreshed( $id, $now - HOUR_IN_SECONDS );
		}
		$this->wp->meta[2][ ResultStore::STATUS ] = array(
			'state'        => 'error',
			'next_attempt' => $now + 600,
		);

		$this->wp->meta[2][ ListSettings::META_KEY ]['query'] = 'edited';
		$this->assertSame( array(), Runner::due_lists( $now ) );
		$this->assertSame( array( 2 ), Runner::due_lists( $now + 600 ) );
	}

	public function test_schedule_single_moves_a_later_event_earlier(): void {
		$now = time();
		Functions\when( 'wp_next_scheduled' )->justReturn( $now + 3 * MINUTE_IN_SECONDS );
		Functions\expect( 'wp_unschedule_event' )->once()->with( $now + 3 * MINUTE_IN_SECONDS, Runner::SINGLE_HOOK, array( 9 ) );
		Functions\expect( 'wp_schedule_single_event' )->once()->with( \Mockery::on( static fn( $t ): bool => $t >= $now && $t < $now + 60 ), Runner::SINGLE_HOOK, array( 9 ) );
		Runner::schedule_single( 9 );
		$this->addToAssertionCount( 2 );
	}

	public function test_schedule_single_keeps_an_earlier_event(): void {
		Functions\when( 'wp_next_scheduled' )->justReturn( time() );
		Functions\expect( 'wp_unschedule_event' )->never();
		Functions\expect( 'wp_schedule_single_event' )->never();
		Runner::schedule_single( 9, 3 * MINUTE_IN_SECONDS );
		$this->addToAssertionCount( 2 );
	}
}
