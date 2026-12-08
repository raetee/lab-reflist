<?php
declare(strict_types=1);

namespace LabReflist\Tests\Storage;

use Brain\Monkey\Functions;
use LabReflist\Model\Record;
use LabReflist\Storage\ResultStore;
use LabReflist\Tests\TestCase;

final class ResultStoreTest extends TestCase {

	public function test_diff_by_uid(): void {
		$a    = new Record( uid: 'MED:1' );
		$b    = new Record( uid: 'MED:2' );
		$c    = new Record( uid: 'MED:3' );
		$diff = ResultStore::diff( array( $a, $b ), array( $b, $c ) );
		$this->assertSame( array( 'MED:3' ), array_map( static fn( Record $r ): string => $r->uid, $diff['new'] ) );
		$this->assertSame( array( 'MED:1' ), array_map( static fn( Record $r ): string => $r->uid, $diff['removed'] ) );
	}

	public function test_records_skip_malformed_rows(): void {
		Functions\expect( 'get_post_meta' )->once()->with( 5, ResultStore::RESULTS, true )->andReturn(
			array(
				( new Record( uid: 'MED:1', title: 'T' ) )->to_array(),
				'junk',
				array( 'title' => 'no uid' ),
			)
		);
		$records = ResultStore::records( 5 );
		$this->assertCount( 1, $records );
		$this->assertSame( 'T', $records[0]->title );
	}

	public function test_no_results_yet(): void {
		Functions\when( 'get_post_meta' )->justReturn( '' );
		$this->assertSame( array(), ResultStore::records( 5 ) );
		$this->assertFalse( ResultStore::has_results( 5 ) );
		$this->assertSame( array(), ResultStore::meta( 5 ) );
		$this->assertSame( array(), ResultStore::status( 5 ) );
	}
}
