<?php
/**
 * HTTP client double that answers from a queue of fixture bodies and records every request.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Tests;

use LabReflist\Http\ClientInterface;
use LabReflist\Http\HttpError;

final class FakeClient implements ClientInterface {

	/** @var array<int, array{url: string, fields: array<string, string|int|float|bool>}> */
	public array $requests = array();

	/** @var array<int, string|HttpError> */
	private array $responses;

	/**
	 * @param array<int, string|HttpError> $responses Bodies (or errors to throw), returned in order.
	 */
	public function __construct( array $responses ) {
		$this->responses = $responses;
	}

	public function post_form( string $url, array $fields ): string {
		$this->requests[] = array(
			'url'    => $url,
			'fields' => $fields,
		);
		if ( array() === $this->responses ) {
			throw new \LogicException( 'FakeClient: unexpected request #' . count( $this->requests ) . ' to ' . $url );
		}
		$next = array_shift( $this->responses );
		if ( $next instanceof HttpError ) {
			throw $next;
		}
		return $next;
	}

	public function remaining(): int {
		return count( $this->responses );
	}
}
