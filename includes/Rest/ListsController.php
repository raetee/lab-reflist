<?php
/**
 * REST: GET lab-reflist/v1/lists — published lists and their views, for the block's pickers.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Rest;

use LabReflist\Admin\PostType;
use LabReflist\Model\ListSettings;
use LabReflist\Support\Options;

/**
 * The list post type is not exposed in the REST API, so the block editor gets the lists here. Anyone
 * who can edit posts may read the list names and view names (nothing else).
 */
final class ListsController {

	/**
	 * Registers the route. Runs on rest_api_init.
	 */
	public static function register_routes(): void {
		register_rest_route(
			PreviewController::NAMESPACE,
			'/lists',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
			)
		);
	}

	/**
	 * Handles the request.
	 */
	public static function handle(): \WP_REST_Response {
		$lists = array();
		foreach ( self::published_lists() as $post ) {
			$lists[] = self::describe( $post->post_name, $post->post_title, PostType::settings( $post->ID ) );
		}
		return new \WP_REST_Response(
			array(
				'lists'  => $lists,
				'shared' => self::names( Options::shared_views() ),
			)
		);
	}

	/**
	 * One list for the response.
	 *
	 * @param string       $slug     List slug.
	 * @param string       $title    List title.
	 * @param ListSettings $settings List settings.
	 * @return array{slug: string, title: string, views: array<int, array{slug: string, name: string}>}
	 */
	public static function describe( string $slug, string $title, ListSettings $settings ): array {
		return array(
			'slug'  => $slug,
			'title' => '' !== $title ? $title : $slug,
			'views' => self::names( $settings->views() ),
		);
	}

	/**
	 * Slugs and names of views.
	 *
	 * @param array<int, array<string, mixed>> $views Views.
	 * @return array<int, array{slug: string, name: string}>
	 */
	private static function names( array $views ): array {
		return array_map(
			static fn( array $view ): array => array(
				'slug' => (string) $view['slug'],
				'name' => (string) $view['name'],
			),
			$views
		);
	}

	/**
	 * Published lists, by title, fetched 100 at a time.
	 *
	 * @return array<\WP_Post>
	 */
	private static function published_lists(): array {
		$all  = array();
		$page = 1;
		do {
			$posts = get_posts(
				array(
					'post_type'   => PostType::NAME,
					'post_status' => 'publish',
					'numberposts' => 100,
					'paged'       => $page,
					'orderby'     => 'title',
					'order'       => 'ASC',
				)
			);

			$all  = array_merge( $all, array_filter( $posts, static fn( $post ): bool => $post instanceof \WP_Post ) );
			$full = 100 === count( $posts );
			++$page;
		} while ( $full && $page <= 50 );
		return $all;
	}
}
