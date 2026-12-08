<?php
declare(strict_types=1);

namespace LabReflist\Tests\Model;

use LabReflist\Model\SearchOptions;
use PHPUnit\Framework\TestCase;

final class SearchOptionsTest extends TestCase {

	public function test_year_range(): void {
		$this->assertNull( ( new SearchOptions() )->year_range( 2026 ) );
		$this->assertSame( array( 2020, 2024 ), ( new SearchOptions( year_from: 2020, year_to: 2024 ) )->year_range( 2026 ) );
		$this->assertSame( array( 2020, 2027 ), ( new SearchOptions( year_from: 2020 ) )->year_range( 2026 ) );
		$this->assertSame( array( 1800, 2010 ), ( new SearchOptions( year_to: 2010 ) )->year_range( 2026 ) );
		$this->assertSame( array( 2020, 2024 ), ( new SearchOptions( year_from: 2024, year_to: 2020 ) )->year_range( 2026 ), 'Swapped years are corrected' );
	}
}
