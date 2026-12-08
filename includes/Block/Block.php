<?php
/**
 * The "Reference list" block (lab-reflist/list): a server-rendered block with a list and a view picker.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Block;

use LabReflist\Frontend\Shortcode;

/**
 * Registered from assets/block/block.json. The editor script is plain JavaScript (no build step). The
 * block saves only the list and view slugs; the HTML always comes from the same code as the shortcode.
 */
final class Block {

	public const NAME = 'lab-reflist/list';

	/**
	 * Registers the block. Runs on init, after the front-end stylesheet is registered.
	 */
	public static function register(): void {
		register_block_type(
			LABRL_DIR . 'assets/block',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
		wp_set_script_translations( generate_block_asset_handle( self::NAME, 'editorScript' ), 'lab-reflist', LABRL_DIR . 'languages' );
	}

	/**
	 * Render callback.
	 *
	 * @param mixed $attributes Block attributes.
	 */
	public static function render( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$html       = Shortcode::render(
			array(
				'list' => is_scalar( $attributes['list'] ?? null ) ? (string) $attributes['list'] : '',
				'view' => is_scalar( $attributes['view'] ?? null ) ? (string) $attributes['view'] : '',
			)
		);
		if ( str_starts_with( $html, '<!--' ) ) {
			return $html;
		}
		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}
}
