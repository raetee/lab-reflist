<?php
/**
 * REST: POST lab-reflist/v1/preview — runs unsaved list settings through the real pipeline.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Rest;

use LabReflist\Activator;
use LabReflist\Http\HttpError;
use LabReflist\Model\ListSettings;
use LabReflist\Model\Record;
use LabReflist\Refresh\Fetcher;
use LabReflist\Refresh\Pipeline;
use LabReflist\Render\AuthorHighlighter;
use LabReflist\Render\CitationFormatter;
use LabReflist\Render\TitleHtml;
use LabReflist\Sources\SourceError;
use LabReflist\Sources\SourceRegistry;
use LabReflist\Storage\ResultStore;
use LabReflist\Support\Options;

/**
 * Capability-checked; the REST nonce (X-WP-Nonce, sent by wp.apiFetch) protects against CSRF.
 * One preview per user every few seconds. Nothing is saved.
 */
final class PreviewController {

	public const NAMESPACE = 'lab-reflist/v1';

	/** Results shown in the preview. */
	public const SHOWN = 25;

	/** Seconds between previews for one user. */
	private const RATE_LIMIT = 5;

	/**
	 * Registers the route. Runs on rest_api_init.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => array( self::class, 'can_preview' ),
				'args'                => array(
					'post_id'  => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'settings' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function can_preview( \WP_REST_Request $request ): bool {
		if ( ! current_user_can( Activator::CAP ) ) {
			return false;
		}
		$post_id = (int) $request->get_param( 'post_id' );
		return 0 === $post_id || current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Handles the request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle( \WP_REST_Request $request ) {
		$lock = 'labrl_preview_' . get_current_user_id();
		if ( false !== get_transient( $lock ) ) {
			return new \WP_Error( 'labrl_rate_limited', __( 'Please wait a few seconds before testing again.', 'lab-reflist' ), array( 'status' => 429 ) );
		}
		// Held while the search runs (Europe PMC can take half a minute), then a short cool-down.
		set_transient( $lock, 1, 2 * MINUTE_IN_SECONDS );
		$response = self::run( $request );
		set_transient( $lock, 1, self::RATE_LIMIT );
		return $response;
	}

	/**
	 * Runs the preview.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function run( \WP_REST_Request $request ) {
		$input    = $request->get_param( 'settings' );
		$settings = ListSettings::from_input( is_array( $input ) ? $input : array(), Options::max_results_cap() );
		if ( '' === trim( (string) $settings->get( 'query' ) ) ) {
			return new \WP_Error( 'labrl_empty_query', __( 'Enter a query first.', 'lab-reflist' ), array( 'status' => 400 ) );
		}

		$options  = Options::all();
		$registry = SourceRegistry::create( Options::contact_email(), (string) $options['ncbi_api_key'], (int) $options['http_timeout'] );
		$source   = $registry->get( (string) $settings->get( 'source' ) );

		try {
			$outcome = Fetcher::run( $settings, $source );
		} catch ( HttpError | SourceError $e ) {
			return new \WP_Error(
				'labrl_source_error',
				/* translators: 1: database name, 2: error message. */
				sprintf( __( '%1$s could not be searched: %2$s', 'lab-reflist' ), $source->label(), wp_specialchars_decode( $e->getMessage() ) ),
				array( 'status' => 502 )
			);
		}

		$formatter = new CitationFormatter( $settings->to_array(), new AuthorHighlighter( $settings->highlight_names() ) );
		$post_id   = (int) $request->get_param( 'post_id' );
		$diff      = null;
		$new_uids  = array();
		if ( $post_id > 0 && ResultStore::has_results( $post_id ) ) {
			$changes  = ResultStore::diff( ResultStore::records( $post_id ), $outcome->records );
			$new_uids = array_flip( array_map( static fn( Record $r ): string => $r->uid, $changes['new'] ) );
			$diff     = array(
				'new'            => count( $changes['new'] ),
				'removed'        => count( $changes['removed'] ),
				'removed_titles' => array_map(
					static fn( Record $r ): string => TitleHtml::text( TitleHtml::sanitize( $r->title ) ),
					array_slice( $changes['removed'], 0, 10 )
				),
			);
		}

		$items = array();
		foreach ( array_slice( $outcome->records, 0, self::SHOWN ) as $record ) {
			$items[] = array(
				'uid'     => $record->uid,
				'html'    => $formatter->format( $record ),
				'exclude' => Pipeline::exclude_line( $record ),
				'title'   => TitleHtml::text( TitleHtml::sanitize( $record->title ) ),
				'is_new'  => isset( $new_uids[ $record->uid ] ),
			);
		}

		return new \WP_REST_Response(
			array(
				'source'     => $source->label(),
				'total_hits' => $outcome->total_hits,
				'count'      => count( $outcome->records ),
				'shown'      => count( $items ),
				'stats'      => $outcome->stats,
				'warnings'   => array_merge( $settings->errors(), $outcome->warnings ),
				'query_sent' => $outcome->query_sent,
				'web_url'    => $outcome->web_url,
				'items'      => $items,
				'diff'       => $diff,
			)
		);
	}
}
