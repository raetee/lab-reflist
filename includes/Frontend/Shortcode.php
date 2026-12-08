<?php
/**
 * The [lab_reflist list="slug"] shortcode.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Frontend;

use LabReflist\Activator;
use LabReflist\Admin\PostType;
use LabReflist\Render\Renderer;

/**
 * Looks up a published list by slug and renders it from stored results (never fetches).
 */
final class Shortcode {

	public const TAG = 'lab_reflist';

	/**
	 * Registers the shortcode. Runs on init.
	 */
	public static function register(): void {
		add_shortcode( self::TAG, array( self::class, 'render' ) );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param mixed $atts Attributes (a string when the shortcode has none).
	 */
	public static function render( $atts ): string {
		$atts = is_array( $atts ) ? $atts : array();
		$slug = sanitize_title( (string) ( $atts['list'] ?? '' ) );
		$list = '' === $slug ? null : self::find( $slug );
		if ( null === $list ) {
			return self::missing( $slug );
		}
		return Renderer::render( $list, ShortcodeAtts::parse( $atts ) );
	}

	/**
	 * The published list with this slug, or null.
	 *
	 * @param string $slug Slug.
	 */
	public static function find( string $slug ): ?\WP_Post {
		$posts = get_posts(
			array(
				'post_type'        => PostType::NAME,
				'name'             => $slug,
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'suppress_filters' => true,
			)
		);
		$post  = $posts[0] ?? null;
		return $post instanceof \WP_Post ? $post : null;
	}

	/**
	 * Output when no published list matches: a notice for list editors, an HTML comment for visitors.
	 *
	 * @param string $slug Requested slug.
	 */
	private static function missing( string $slug ): string {
		if ( current_user_can( Activator::CAP ) ) {
			$message = '' === $slug
				? __( 'Reference list: add the list slug to the shortcode, e.g. [lab_reflist list="team"].', 'lab-reflist' )
				/* translators: %s: list slug. */
				: sprintf( __( 'Reference list: there is no published list with the slug "%s". Check the shortcode, or publish the list. (Only list editors see this message.)', 'lab-reflist' ), $slug );
			return '<p class="labrl-notice">' . esc_html( $message ) . '</p>';
		}
		return '<!-- lab-reflist: list not found -->';
	}
}
