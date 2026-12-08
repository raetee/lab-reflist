<?php
/**
 * The only way sources talk to the network, so tests can replace it with saved fixtures.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Http;

/**
 * HTTP client contract.
 */
interface ClientInterface {

	/**
	 * Sends a form-encoded POST and returns the response body of a 2xx response.
	 *
	 * @param string                                  $url    Endpoint URL.
	 * @param array<string, string|int|float|bool>    $fields Form fields.
	 * @return string Response body.
	 * @throws HttpError On network failure or a non-2xx status after retries.
	 */
	public function post_form( string $url, array $fields ): string;
}
