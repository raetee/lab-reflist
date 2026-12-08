<?php
declare(strict_types=1);

namespace LabReflist\Tests\Http;

use Brain\Monkey\Functions;
use LabReflist\Http\Client;
use LabReflist\Http\HttpError;
use LabReflist\Tests\TestCase;

final class ClientTest extends TestCase {

	/** @var array<int, float> */
	private array $sleeps = array();

	/** @var array<int, array<string, mixed>> */
	private array $calls = array();

	/**
	 * Fakes wp_safe_remote_request with a queue of responses: arrays like ['code' => 200, 'body' => '...'] or WP_Error.
	 *
	 * @param array<int, array{code: int, body: string}|\WP_Error> $queue Responses.
	 */
	private function fake_http( array $queue ): void {
		Functions\when( 'wp_safe_remote_request' )->alias(
			function ( string $url, array $args ) use ( &$queue ) {
				$this->calls[] = array( 'url' => $url ) + $args;
				return array_shift( $queue );
			}
		);
		Functions\when( 'is_wp_error' )->alias( static fn( $thing ) => $thing instanceof \WP_Error );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( static fn( $r ) => $r['code'] );
		Functions\when( 'wp_remote_retrieve_body' )->alias( static fn( $r ) => $r['body'] );
	}

	private function client( int $retries = 2 ): Client {
		return new Client(
			'UA/1',
			15,
			$retries,
			2.0,
			function ( float $s ): void {
				$this->sleeps[] = $s;
			}
		);
	}

	/**
	 * @return array{code: int, body: string}
	 */
	private static function resp( int $code, string $body ): array {
		return array(
			'code' => $code,
			'body' => $body,
		);
	}

	/**
	 * @return array<string, int|string>
	 */
	private static function form(): array {
		return array(
			'a' => 1,
			'b' => 'two',
		);
	}

	public function test_success_returns_body_and_sends_expected_args(): void {
		$this->fake_http( array( self::resp( 200, '{"ok":1}' ) ) );
		$this->assertSame( '{"ok":1}', $this->client()->post_form( 'https://example.org/x', self::form() ) );

		$call = $this->calls[0];
		$this->assertSame( 'https://example.org/x', $call['url'] );
		$this->assertSame( 'POST', $call['method'] );
		$this->assertSame( 15, $call['timeout'] );
		$this->assertSame( 'UA/1', $call['user-agent'] );
		$this->assertSame( array_map( 'strval', self::form() ), $call['body'] );
		$this->assertSame( array(), $this->sleeps );
	}

	public function test_retries_5xx_and_429_with_backoff_then_succeeds(): void {
		$this->fake_http(
			array(
				self::resp( 503, 'busy' ),
				self::resp( 429, 'slow down' ),
				self::resp( 200, 'ok' ),
			)
		);
		$this->assertSame( 'ok', $this->client()->post_form( 'https://example.org', array() ) );
		$this->assertSame( array( 2.0, 4.0 ), $this->sleeps );
	}

	public function test_gives_up_after_max_retries(): void {
		$this->fake_http(
			array(
				new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ),
				new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ),
				new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ),
			)
		);
		try {
			$this->client()->post_form( 'https://example.org', array() );
			$this->fail( 'Expected HttpError' );
		} catch ( HttpError $e ) {
			$this->assertSame( 0, $e->status_code );
			$this->assertStringContainsString( 'Operation timed out', $e->getMessage() );
		}
		$this->assertCount( 3, $this->calls );
		$this->assertSame( array( 2.0, 4.0 ), $this->sleeps );
	}

	public function test_client_errors_are_not_retried(): void {
		$this->fake_http( array( self::resp( 404, str_repeat( 'x', 600 ) ) ) );
		try {
			$this->client()->post_form( 'https://example.org', array() );
			$this->fail( 'Expected HttpError' );
		} catch ( HttpError $e ) {
			$this->assertSame( 404, $e->status_code );
			$this->assertSame( 500, strlen( $e->body ), 'Body kept for diagnosis, truncated' );
		}
		$this->assertCount( 1, $this->calls );
		$this->assertSame( array(), $this->sleeps );
	}

	public function test_error_message_includes_the_databases_reason(): void {
		// Body as returned by NCBI for a wrong API key (checked live on 2026-12-08).
		$this->fake_http( array( self::resp( 400, "{\"error\":\"API key invalid\",\"api-key\":\"x\",\"type\":\"invalid\",\n\"status\":\"unknown\"}" ) ) );
		try {
			$this->client()->post_form( 'https://example.org', array() );
			$this->fail( 'Expected HttpError' );
		} catch ( HttpError $e ) {
			$this->assertSame( 'The data source returned HTTP status 400: API key invalid', $e->getMessage() );
		}
	}

	public function test_error_message_without_a_readable_reason(): void {
		$this->fake_http( array( self::resp( 404, '<html>Not found</html>' ) ) );
		try {
			$this->client()->post_form( 'https://example.org', array() );
			$this->fail( 'Expected HttpError' );
		} catch ( HttpError $e ) {
			$this->assertSame( 'The data source returned HTTP status 404.', $e->getMessage() );
		}
	}

	public function test_user_agent_string(): void {
		$this->assertSame(
			'LabReflist/0.0.0-test (WordPress plugin; https://lab.example; mailto:pi@lab.example)',
			Client::user_agent( 'https://lab.example', 'pi@lab.example' )
		);
		$this->assertSame( 'LabReflist/0.0.0-test (WordPress plugin; https://lab.example)', Client::user_agent( 'https://lab.example', '' ) );
	}
}
