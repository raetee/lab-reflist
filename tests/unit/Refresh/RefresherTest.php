<?php
declare(strict_types=1);

namespace LabReflist\Tests\Refresh;

use Brain\Monkey\Functions;
use LabReflist\Cache\HtmlCache;
use LabReflist\Http\HttpError;
use LabReflist\Model\ListSettings;
use LabReflist\Model\Record;
use LabReflist\Model\SearchResult;
use LabReflist\Refresh\Refresher;
use LabReflist\Refresh\Schedule;
use LabReflist\Sources\SourceError;
use LabReflist\Sources\SourceRegistry;
use LabReflist\Storage\ResultStore;
use LabReflist\Tests\FakeWordPress;
use LabReflist\Tests\StubSource;
use LabReflist\Tests\TestCase;

final class RefresherTest extends TestCase {

	private const LIST_ID = 7;

	private FakeWordPress $wp;

	protected function setUp(): void {
		parent::setUp();
		$this->wp = new FakeWordPress();
		$this->wp->install();
		$this->wp->posts[ self::LIST_ID ] = new \WP_Post(
			array(
				'ID'        => self::LIST_ID,
				'post_type' => 'labrl_list',
			)
		);

		$this->wp->meta[ self::LIST_ID ][ ListSettings::META_KEY ] = array(
			'source' => 'europepmc',
			'query'  => 'AUTH:"Smith J"',
		);
	}

	private static function answer( string ...$uids ): SearchResult {
		$records = array_map(
			static fn( string $uid ): Record => new Record( uid: $uid, title: 'Title ' . $uid, year: 2024, pub_date: '2024-01-01' ),
			$uids
		);
		return new SearchResult( $records, count( $records ), 'q' );
	}

	private static function registry( StubSource $source ): SourceRegistry {
		$registry = new SourceRegistry();
		$registry->add( $source );
		return $registry;
	}

	/** @return array<string> */
	private static function stored_uids(): array {
		return array_map( static fn( Record $r ): string => $r->uid, ResultStore::records( self::LIST_ID ) );
	}

	/** Runs a successful refresh first, so the list has good stored results. */
	private function store_good_results(): void {
		$result = Refresher::refresh( self::LIST_ID, 'manual', self::registry( new StubSource( self::answer( 'MED:1', 'MED:2' ) ) ) );
		$this->assertSame( 'ok', $result['state'] );
	}

	public function test_success_saves_results_meta_and_status(): void {
		$result = Refresher::refresh( self::LIST_ID, 'manual', self::registry( new StubSource( self::answer( 'MED:1', 'MED:2' ) ) ) );

		$this->assertSame( 'ok', $result['state'] );
		$this->assertSame( 2, $result['count'] );
		$this->assertFalse( $result['kept'] );
		$this->assertSame( array( 'MED:1', 'MED:2' ), self::stored_uids() );

		$meta = ResultStore::meta( self::LIST_ID );
		$this->assertSame( 'europepmc', $meta['source'] );
		$this->assertSame( 2, $meta['count'] );
		$this->assertFalse( Schedule::needs_refresh( $meta, \LabReflist\Admin\PostType::settings( self::LIST_ID )->fetch_hash() ) );

		$status = ResultStore::status( self::LIST_ID );
		$this->assertSame( 'ok', $status['state'] );
		$this->assertSame( 0, $status['failures'] );
		$this->assertSame( 1, $this->wp->meta[ self::LIST_ID ][ HtmlCache::GEN_META ], 'Cached HTML is invalidated' );
		$this->assertArrayHasKey( 'last_ok', $this->wp->options[ Refresher::SOURCE_STATUS_OPTION ]['europepmc'] );
		$this->assertArrayNotHasKey( 'labrl_lock_list_' . self::LIST_ID, $this->wp->options, 'Lock released' );
	}

	public function test_network_failure_keeps_old_results_and_backs_off(): void {
		$this->store_good_results();

		$before = time();
		$result = Refresher::refresh( self::LIST_ID, 'cron', self::registry( new StubSource( new HttpError( 'Connection timed out' ) ) ) );

		$this->assertSame( 'error', $result['state'] );
		$this->assertTrue( $result['kept'] );
		$this->assertSame( 2, $result['count'] );
		$this->assertSame( array( 'MED:1', 'MED:2' ), self::stored_uids(), 'A failed refresh must never replace good results' );

		$status = ResultStore::status( self::LIST_ID );
		$this->assertSame( 1, $status['failures'] );
		$this->assertSame( 'Connection timed out', $status['message'] );
		$this->assertGreaterThanOrEqual( $before + Schedule::BACKOFF_START, $status['next_attempt'] );
		$this->assertSame( 'Connection timed out', $this->wp->options[ Refresher::SOURCE_STATUS_OPTION ]['europepmc']['last_error'] );
		$this->assertArrayNotHasKey( 'labrl_lock_list_' . self::LIST_ID, $this->wp->options, 'Lock released after a failure' );
	}

	public function test_consecutive_failures_double_the_wait(): void {
		$registry = self::registry( new StubSource( new SourceError( 'Europe PMC reported an error' ) ) );
		Refresher::refresh( self::LIST_ID, 'cron', $registry );
		$before = time();
		Refresher::refresh( self::LIST_ID, 'cron', $registry );

		$status = ResultStore::status( self::LIST_ID );
		$this->assertSame( 2, $status['failures'] );
		$this->assertGreaterThanOrEqual( $before + 2 * Schedule::BACKOFF_START, $status['next_attempt'] );
	}

	public function test_success_after_failure_resets_failures(): void {
		Refresher::refresh( self::LIST_ID, 'cron', self::registry( new StubSource( new HttpError( 'down' ) ) ) );
		$this->store_good_results();
		$status = ResultStore::status( self::LIST_ID );
		$this->assertSame( 0, $status['failures'] );
		$this->assertSame( 0, $status['next_attempt'] );
	}

	public function test_unreliable_result_keeps_old_results(): void {
		$this->store_good_results();

		$answer = new SearchResult( array( new Record( uid: 'MED:9', year: 2024 ) ), 1, 'q', array( 'Term not found: Smiht' ), true );
		$result = Refresher::refresh( self::LIST_ID, 'cron', self::registry( new StubSource( $answer ) ) );

		$this->assertSame( 'error', $result['state'] );
		$this->assertTrue( $result['kept'] );
		$this->assertSame( array( 'MED:1', 'MED:2' ), self::stored_uids() );
		$this->assertContains( 'Term not found: Smiht', ResultStore::status( self::LIST_ID )['warnings'] );
	}

	public function test_unreliable_result_is_saved_when_nothing_was_stored(): void {
		$answer = new SearchResult( array( new Record( uid: 'MED:9', year: 2024 ) ), 1, 'q', array(), true );
		$result = Refresher::refresh( self::LIST_ID, 'save', self::registry( new StubSource( $answer ) ) );
		$this->assertSame( 'ok', $result['state'] );
		$this->assertSame( array( 'MED:9' ), self::stored_uids() );
	}

	public function test_sudden_empty_result_keeps_old_results(): void {
		$this->store_good_results();
		$result = Refresher::refresh( self::LIST_ID, 'cron', self::registry( new StubSource( new SearchResult() ) ) );
		$this->assertSame( 'error', $result['state'] );
		$this->assertSame( array( 'MED:1', 'MED:2' ), self::stored_uids() );
	}

	public function test_empty_query_fails_without_searching(): void {
		$this->wp->meta[ self::LIST_ID ][ ListSettings::META_KEY ]['query'] = '  ';

		$source = new StubSource( self::answer( 'MED:1' ) );
		$result = Refresher::refresh( self::LIST_ID, 'manual', self::registry( $source ) );
		$this->assertSame( 'error', $result['state'] );
		$this->assertSame( 0, $source->searches );
		$this->assertSame( array(), self::stored_uids() );
	}

	public function test_busy_when_locked(): void {
		$this->wp->options[ 'labrl_lock_list_' . self::LIST_ID ] = time() + 600;

		$source = new StubSource( self::answer( 'MED:1' ) );
		$result = Refresher::refresh( self::LIST_ID, 'manual', self::registry( $source ) );
		$this->assertSame( 'busy', $result['state'] );
		$this->assertSame( 0, $source->searches );
		$this->assertArrayHasKey( 'labrl_lock_list_' . self::LIST_ID, $this->wp->options, "Someone else's lock is left alone" );
	}

	public function test_stale_lock_is_taken_over(): void {
		$this->wp->options[ 'labrl_lock_list_' . self::LIST_ID ] = time() - 1;
		$result = Refresher::refresh( self::LIST_ID, 'manual', self::registry( new StubSource( self::answer( 'MED:1' ) ) ) );
		$this->assertSame( 'ok', $result['state'] );
	}

	public function test_missing_or_wrong_post_type(): void {
		Functions\when( 'get_post' )->justReturn( new \WP_Post( array( 'ID' => 3 ) ) );
		$this->assertSame( 'error', Refresher::refresh( 3, 'manual' )['state'] );
	}
}
