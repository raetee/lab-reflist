<?php
/**
 * Registers the list post type, its revisioned settings meta, and the "Reference Lists" menu.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Admin;

use LabReflist\Activator;
use LabReflist\Model\ListSettings;
use LabReflist\Support\Options;

/**
 * A list is a non-public post: no front-end URL, not in REST, not searchable. Its title is the label,
 * post_name is the slug used in shortcodes, and its settings live in one revisioned meta value.
 */
final class PostType {

	public const NAME = 'labrl_list';

	/**
	 * Registers the post type and meta. Runs on init.
	 */
	public static function register(): void {
		$cap = Activator::CAP;
		register_post_type(
			self::NAME,
			array(
				'labels'              => array(
					'name'               => __( 'Reference Lists', 'lab-reflist' ),
					'singular_name'      => __( 'Reference List', 'lab-reflist' ),
					'menu_name'          => __( 'Reference Lists', 'lab-reflist' ),
					'all_items'          => __( 'All Lists', 'lab-reflist' ),
					'add_new'            => __( 'Add New', 'lab-reflist' ),
					'add_new_item'       => __( 'Add New Reference List', 'lab-reflist' ),
					'edit_item'          => __( 'Edit Reference List', 'lab-reflist' ),
					'new_item'           => __( 'New Reference List', 'lab-reflist' ),
					'search_items'       => __( 'Search Reference Lists', 'lab-reflist' ),
					'not_found'          => __( 'No reference lists found.', 'lab-reflist' ),
					'not_found_in_trash' => __( 'No reference lists found in Trash.', 'lab-reflist' ),
					'item_published'     => __( 'Reference list published.', 'lab-reflist' ),
					'item_updated'       => __( 'Reference list updated.', 'lab-reflist' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'menu_icon'           => 'dashicons-book-alt',
				'menu_position'       => 26,
				'supports'            => array( 'title', 'revisions', 'author' ),
				'rewrite'             => false,
				'query_var'           => false,
				'has_archive'         => false,
				'map_meta_cap'        => true,
				'capability_type'     => array( 'labrl_list', 'labrl_lists' ),
				'capabilities'        => array(
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'edit_private_posts'     => $cap,
					'edit_published_posts'   => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_posts'           => $cap,
					'delete_private_posts'   => $cap,
					'delete_published_posts' => $cap,
					'delete_others_posts'    => $cap,
					'create_posts'           => $cap,
					'read'                   => 'read',
				),
			)
		);

		register_post_meta(
			self::NAME,
			ListSettings::META_KEY,
			array(
				'type'              => 'object',
				'single'            => true,
				'show_in_rest'      => false,
				'revisions_enabled' => true,
				'auth_callback'     => static fn(): bool => current_user_can( Activator::CAP ),
			)
		);
	}

	/**
	 * Settings for a list post, merged over the defaults.
	 *
	 * @param int $post_id Post id.
	 */
	public static function settings( int $post_id ): ListSettings {
		$options = Options::all();
		return ListSettings::from_stored(
			get_post_meta( $post_id, ListSettings::META_KEY, true ),
			Options::max_results_cap(),
			$options['display']
		);
	}

	/**
	 * The shortcode for a slug.
	 *
	 * @param string $slug List slug.
	 * @param string $view View slug; '' for the default view.
	 */
	public static function shortcode( string $slug, string $view = '' ): string {
		$view_att = '' === $view ? '' : ' view="' . $view . '"';
		return '[lab_reflist list="' . $slug . '"' . $view_att . ']';
	}

	/**
	 * Adds the revision comparison row for the list settings ("Settings" diff), so editors can see
	 * what changed between revisions. Filter: wp_get_revision_ui_diff.
	 *
	 * @param mixed               $fields Diff rows.
	 * @param \WP_Post|false|null $from   Older revision.
	 * @param \WP_Post            $to     Newer revision.
	 * @return array<int, array<string, string>>
	 */
	public static function revision_diff( $fields, $from, $to ): array {
		$fields = is_array( $fields ) ? $fields : array();
		$parent = get_post( (int) $to->post_parent );
		if ( ! $parent instanceof \WP_Post || ( self::NAME !== $parent->post_type && self::NAME !== $to->post_type ) ) {
			return $fields;
		}
		$text = static function ( $post ): string {
			if ( ! $post instanceof \WP_Post ) {
				return '';
			}
			$values = get_post_meta( $post->ID, ListSettings::META_KEY, true );
			if ( ! is_array( $values ) ) {
				return '';
			}
			$lines = array();
			foreach ( $values as $key => $value ) {
				if ( 'views' === $key && is_array( $value ) ) {
					foreach ( $value as $view ) {
						$lines[] = 'view: ' . self::view_summary( is_array( $view ) ? $view : array() );
					}
					continue;
				}
				if ( is_array( $value ) ) {
					$value = implode( ', ', array_map( 'strval', $value ) );
				} elseif ( is_bool( $value ) ) {
					$value = $value ? 'yes' : 'no';
				}
				$lines[] = $key . ': ' . (string) $value;
			}
			return implode( "\n", $lines );
		};
		$diff = wp_text_diff(
			$text( $from ),
			$text( $to ),
			array( 'show_split_view' => true )
		);
		if ( '' !== (string) $diff ) {
			$fields[] = array(
				'id'   => ListSettings::META_KEY,
				'name' => __( 'List settings', 'lab-reflist' ),
				'diff' => (string) $diff,
			);
		}
		return $fields;
	}

	/**
	 * One view as a line of text for the revision comparison, e.g. "Home page (home-page) layout=ul …".
	 *
	 * @param array<mixed> $view Stored view.
	 */
	public static function view_summary( array $view ): string {
		$name  = is_scalar( $view['name'] ?? null ) ? (string) $view['name'] : '';
		$slug  = is_scalar( $view['slug'] ?? null ) ? (string) $view['slug'] : '';
		$parts = array();
		foreach ( $view as $key => $value ) {
			if ( 'name' === $key || 'slug' === $key || ! ( is_scalar( $value ) || null === $value ) ) {
				continue;
			}
			if ( is_bool( $value ) ) {
				$value = $value ? 'yes' : 'no';
			}
			$parts[] = $key . '=' . (string) $value;
		}
		return trim( $name . ' (' . $slug . ') ' . implode( ' ', $parts ) );
	}
}
