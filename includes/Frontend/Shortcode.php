<?php
/**
 * The [lab_reflist list="slug" view="view-slug"] shortcode.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Frontend;

use LabReflist\Activator;
use LabReflist\Admin\PostType;
use LabReflist\Model\ListSettings;
use LabReflist\Render\Renderer;
use LabReflist\Support\Options;

/**
 * Looks up a published list by slug and renders one of its views from stored results (never
 * fetches). All display settings live in the list's views; the shortcode only picks one.
 */
final class Shortcode {

	public const TAG = 'lab_reflist';

	/** The attributes the shortcode understands. */
	private const KNOWN = array( 'list', 'view' );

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
		$slug = sanitize_title( is_scalar( $atts['list'] ?? null ) ? (string) $atts['list'] : '' );
		$list = '' === $slug ? null : self::find( $slug );
		if ( null === $list ) {
			return self::missing( $slug );
		}

		$settings = PostType::settings( $list->ID );
		$view     = ListSettings::slugify( is_scalar( $atts['view'] ?? null ) ? (string) $atts['view'] : '' );
		$shared   = Options::shared_views();
		$notice   = self::notice_for_editors( $atts, $view, $settings, $shared );
		if ( null === $settings->resolve_view( $view, $shared ) ) {
			$view = '';
		}
		return $notice . Renderer::render( $list, $view );
	}

	/**
	 * Problems with the shortcode, as a notice that only list editors see; '' if none (or a visitor).
	 * Problems: an unknown view, or attributes other than list and view (display settings belong in the
	 * list's views).
	 *
	 * @param array<int|string, mixed>         $atts     Attributes.
	 * @param string                           $view     Requested view slug.
	 * @param ListSettings                     $settings List settings.
	 * @param array<int, array<string, mixed>> $shared   Shared views.
	 */
	public static function notice_for_editors( array $atts, string $view, ListSettings $settings, array $shared = array() ): string {
		if ( ! current_user_can( Activator::CAP ) ) {
			return '';
		}
		$messages = array();
		if ( null === $settings->resolve_view( $view, $shared ) ) {
			/* translators: %s: view slug. */
			$messages[] = sprintf( __( 'There is no view "%s" in this list or in the shared views, so the default view is shown.', 'lab-reflist' ), $view );
		}
		$unknown = array_diff( array_map( 'strval', array_keys( $atts ) ), self::KNOWN );
		if ( array() !== $unknown ) {
			$messages[] = sprintf(
				/* translators: %s: comma-separated attribute names. */
				__( 'The shortcode ignores %s. Set how a list looks in its views, on the list\'s edit screen, and pick a view with view="…".', 'lab-reflist' ),
				implode( ', ', $unknown )
			);
		}
		if ( array() === $messages ) {
			return '';
		}
		/* translators: %s: problem description. */
		$text = sprintf( __( 'Reference list: %s (Only list editors see this message.)', 'lab-reflist' ), implode( ' ', $messages ) );
		return '<p class="labrl-notice">' . esc_html( $text ) . '</p>';
	}

	/**
	 * The published list with this slug, or null.
	 *
	 * @param string $slug Slug.
	 */
	public static function find( string $slug ): ?\WP_Post {
		$posts = get_posts(
			array(
				'post_type'   => PostType::NAME,
				'name'        => $slug,
				'post_status' => 'publish',
				'numberposts' => 1,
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
			$message = __( 'Reference list: add the list slug to the shortcode, e.g. [lab_reflist list="team"].', 'lab-reflist' );
			if ( '' !== $slug ) {
				/* translators: %s: list slug. */
				$message = sprintf( __( 'Reference list: there is no published list with the slug "%s". Check the shortcode, or publish the list. (Only list editors see this message.)', 'lab-reflist' ), $slug );
			}
			return '<p class="labrl-notice">' . esc_html( $message ) . '</p>';
		}
		return '<!-- lab-reflist: list not found -->';
	}
}
