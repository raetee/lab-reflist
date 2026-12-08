<?php
/**
 * REST: POST lab-reflist/v1/build-query — the "Build an author query" helper.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Rest;

use LabReflist\Activator;
use LabReflist\Model\ListSettings;
use LabReflist\Sources\AuthorQueryBuilder;

/**
 * Pure text processing; no external requests.
 */
final class QueryHelperController {

	/**
	 * Registers the route. Runs on rest_api_init.
	 */
	public static function register_routes(): void {
		register_rest_route(
			PreviewController::NAMESPACE,
			'/build-query',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => static fn(): bool => current_user_can( Activator::CAP ),
				'args'                => array(
					'source' => array(
						'type'    => 'string',
						'enum'    => ListSettings::SOURCES,
						'default' => 'europepmc',
					),
					'fields' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Handles the request.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function handle( \WP_REST_Request $request ): \WP_REST_Response {
		$fields = $request->get_param( 'fields' );
		$clean  = array();
		foreach ( is_array( $fields ) ? $fields : array() as $key => $value ) {
			if ( is_string( $key ) && is_scalar( $value ) ) {
				$clean[ sanitize_key( $key ) ] = sanitize_textarea_field( (string) $value );
			}
		}
		return new \WP_REST_Response( AuthorQueryBuilder::build( (string) $request->get_param( 'source' ), $clean ) );
	}
}
