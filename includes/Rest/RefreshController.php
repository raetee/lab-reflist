<?php
/**
 * REST: POST lab-reflist/v1/lists/{id}/refresh — "Refresh now" and the refresh after saving.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Rest;

use LabReflist\Activator;
use LabReflist\Admin\ListEditor;
use LabReflist\Refresh\Refresher;

/**
 * Runs the refresh in its own request, so saving a list never waits for (or fails because of) a slow
 * database. Capability-checked; the REST nonce protects against CSRF.
 */
final class RefreshController {

	/**
	 * Registers the route. Runs on rest_api_init.
	 */
	public static function register_routes(): void {
		register_rest_route(
			PreviewController::NAMESPACE,
			'/lists/(?P<id>\d+)/refresh',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => static fn( \WP_REST_Request $request ): bool => current_user_can( Activator::CAP )
					&& current_user_can( 'edit_post', (int) $request['id'] ),
				'args'                => array(
					'id'      => array(
						'type'     => 'integer',
						'required' => true,
					),
					'trigger' => array(
						'type'    => 'string',
						'enum'    => array( 'manual', 'save' ),
						'default' => 'manual',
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
		Refresher::allow_long_request();
		$post_id = (int) $request['id'];
		$result  = Refresher::refresh( $post_id, (string) $request->get_param( 'trigger' ) );

		$result['panel'] = ListEditor::status_panel_html( $post_id );
		return new \WP_REST_Response( $result );
	}
}
