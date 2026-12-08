<?php
/**
 * The source answered, but the answer is an error or is malformed.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Sources;

/**
 * Thrown by sources. The message is safe to show to list managers.
 */
final class SourceError extends \RuntimeException {

	/**
	 * Decodes a JSON object body or throws.
	 *
	 * @param string $body        Response body.
	 * @param string $source_name For the error message, e.g. "Europe PMC".
	 * @return array<string, mixed>
	 * @throws SourceError When the body is not a JSON object.
	 */
	public static function decode_json( string $body, string $source_name ): array {
		try {
			$data = json_decode( $body, true, 64, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $e ) {
			$data = null;
		}
		if ( ! is_array( $data ) ) {
			throw new self(
				/* translators: %s: data source name, e.g. "Europe PMC". */
				sprintf( __( '%s returned a response that is not valid JSON.', 'lab-reflist' ), $source_name )
			);
		}
		return $data;
	}
}
