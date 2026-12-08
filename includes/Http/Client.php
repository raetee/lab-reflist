<?php
/**
 * HTTP client built on wp_safe_remote_request(), with timeout, retries and a descriptive User-Agent.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Http;

/**
 * Retries network errors, HTTP 429 and 5xx with exponential backoff; other statuses fail at once.
 */
final class Client implements ClientInterface {

	/**
	 * Waits between retries.
	 *
	 * @var callable(float): void
	 */
	private $sleeper;

	/**
	 * Constructor.
	 *
	 * @param string        $user_agent  Full User-Agent header value.
	 * @param int           $timeout     Seconds per attempt.
	 * @param int           $max_retries Retries after the first attempt.
	 * @param float         $base_delay  Seconds before the first retry; doubles each time.
	 * @param callable|null $sleeper     Receives seconds to wait; injectable for tests.
	 */
	public function __construct(
		private readonly string $user_agent,
		private readonly int $timeout = 30,
		private readonly int $max_retries = 2,
		private readonly float $base_delay = 2.0,
		?callable $sleeper = null,
	) {
		$this->sleeper = $sleeper ?? static function ( float $seconds ): void {
			usleep( (int) round( $seconds * 1_000_000 ) );
		};
	}

	/**
	 * Builds the User-Agent string sent to the APIs.
	 *
	 * @param string $site_url Site home URL.
	 * @param string $email    Contact email; omitted when empty.
	 */
	public static function user_agent( string $site_url, string $email ): string {
		$ua = 'LabReflist/' . ( defined( 'LABRL_VERSION' ) ? LABRL_VERSION : 'dev' ) . ' (WordPress plugin; ' . $site_url;
		if ( '' !== $email ) {
			$ua .= '; mailto:' . $email;
		}
		return $ua . ')';
	}

	/**
	 * Sends a form-encoded POST and returns the response body of a 2xx response.
	 *
	 * @param string                               $url    Endpoint URL.
	 * @param array<string, string|int|float|bool> $fields Form fields.
	 * @return string Response body.
	 * @throws HttpError On network failure or a non-2xx status after retries.
	 */
	public function post_form( string $url, array $fields ): string {
		$args = array(
			'method'      => 'POST',
			'timeout'     => $this->timeout,
			'redirection' => 2,
			'user-agent'  => $this->user_agent,
			'headers'     => array( 'Accept' => 'application/json' ),
			'body'        => array_map( 'strval', $fields ),
		);

		$attempt = 0;
		while ( true ) {
			$response = wp_safe_remote_request( $url, $args );

			if ( is_wp_error( $response ) ) {
				$error = new HttpError(
					/* translators: %s: error message from WordPress, e.g. a timeout. */
					esc_html( sprintf( __( 'Could not connect to the data source: %s', 'lab-reflist' ), $response->get_error_message() ) )
				);
			} else {
				$status = (int) wp_remote_retrieve_response_code( $response );
				$body   = (string) wp_remote_retrieve_body( $response );
				if ( $status >= 200 && $status < 300 ) {
					return $body;
				}
				$reason = self::reason( $body );
				if ( '' !== $reason ) {
					/* translators: 1: HTTP status code, e.g. 400; 2: the database's own explanation, e.g. "API key invalid". */
					$message = sprintf( __( 'The data source returned HTTP status %1$d: %2$s', 'lab-reflist' ), $status, $reason );
				} else {
					/* translators: %d: HTTP status code, e.g. 503. */
					$message = sprintf( __( 'The data source returned HTTP status %d.', 'lab-reflist' ), $status );
				}

				$error = new HttpError(
					esc_html( $message ),
					(int) $status,
					esc_html( substr( trim( $body ), 0, 500 ) )
				);
			}

			$retryable = 0 === $error->status_code || 429 === $error->status_code || $error->status_code >= 500;
			if ( ! $retryable || $attempt >= $this->max_retries ) {
				throw $error;
			}
			( $this->sleeper )( $this->base_delay * ( 2 ** $attempt ) );
			++$attempt;
		}
	}

	/**
	 * The database's short explanation in an error body, e.g. NCBI's {"error":"API key invalid"} or
	 * Europe PMC's "errMsg". A pattern rather than json_decode, because NCBI error bodies are not
	 * always valid JSON.
	 *
	 * @param string $body Response body.
	 */
	private static function reason( string $body ): string {
		if ( 1 !== preg_match( '/"(?:error|errMsg)"\s*:\s*"([^"\\\\]{1,200})"/', $body, $m ) ) {
			return '';
		}
		return trim( $m[1] );
	}
}
