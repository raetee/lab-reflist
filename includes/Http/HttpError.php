<?php
/**
 * Network or HTTP status failure.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Http;

/**
 * Thrown by ClientInterface implementations. The message is safe to show to list managers.
 */
final class HttpError extends \RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string $message     Human-readable message.
	 * @param int    $status_code HTTP status, or 0 for network errors such as timeouts.
	 * @param string $body        Response body, if any (trimmed), to help diagnose API errors.
	 */
	public function __construct( string $message, public readonly int $status_code = 0, public readonly string $body = '' ) {
		parent::__construct( $message, $status_code );
	}
}
