<?php
/**
 * The source answered, but the answer is an error or is malformed.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Sources;

/**
 * Thrown by sources. Messages are HTML-escaped when created (escaping again on output is harmless,
 * because esc_html() does not double-encode).
 */
final class SourceError extends \RuntimeException {

	/**
	 * Decodes a JSON object body or throws.
	 *
	 * NCBI error responses can contain raw line breaks inside strings, which is invalid JSON. Control
	 * characters are never meaningful in these APIs' JSON, so on failure they are replaced with spaces
	 * and decoding is tried once more.
	 *
	 * @param string $body        Response body.
	 * @param string $source_name For the error message, e.g. "Europe PMC".
	 * @return array<string, mixed>
	 * @throws SourceError When the body is not a JSON object.
	 */
	public static function decode_json( string $body, string $source_name ): array {
		$data = self::try_decode( $body );
		if ( null === $data ) {
			$data = self::try_decode( (string) preg_replace( '/[\x00-\x1F]+/', ' ', $body ) );
		}
		if ( null === $data ) {
			throw new SourceError(
				/* translators: %s: data source name, e.g. "Europe PMC". */
				esc_html( sprintf( __( '%s returned a response that is not valid JSON.', 'lab-reflist' ), $source_name ) )
			);
		}
		return $data;
	}

	/**
	 * Throws an error carrying a message reported by the source itself.
	 *
	 * @param string $source_name Data source name, e.g. "PubMed".
	 * @param string $message     The source's error message.
	 * @throws SourceError Always.
	 */
	public static function throw_reported( string $source_name, string $message ): never {
		throw new SourceError(
			/* translators: 1: data source name, 2: error message from that source. */
			esc_html( sprintf( __( '%1$s reported an error: %2$s', 'lab-reflist' ), $source_name, trim( $message ) ) )
		);
	}

	/**
	 * Throws an error for a response that decoded but lacks expected fields.
	 *
	 * @param string $source_name Data source name.
	 * @throws SourceError Always.
	 */
	public static function throw_incomplete( string $source_name ): never {
		throw new SourceError(
			/* translators: %s: data source name. */
			esc_html( sprintf( __( '%s returned an incomplete response.', 'lab-reflist' ), $source_name ) )
		);
	}

	/**
	 * Decodes to an array, or null.
	 *
	 * @param string $body JSON text.
	 * @return array<string, mixed>|null
	 */
	private static function try_decode( string $body ): ?array {
		try {
			$data = json_decode( $body, true, 64, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $e ) {
			return null;
		}
		return is_array( $data ) ? $data : null;
	}
}
